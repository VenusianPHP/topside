<?php

use Surface\Painting\Painting;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Shading\GlyphBlock;
use Surface\Painting\Testing\BoxRun;
use Surface\Painting\Testing\BoxGlyphs;
use Surface\Painting\Testing\BoxGlyphsServiceProvider;
use Surface\Painting\Routing\PaintingWorkerHost;
use Surface\Fonts\TextSettingManager;
use Surface\Contracts\Fonts\GlyphPage;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\VertexStep;
use Surface\Contracts\Painting\Shading\BlendFactor;
use Venusian\Topside\Tests\Fixtures\Fonts\TestSetLine;
use Venusian\Topside\Tests\Fixtures\Fonts\TestTextSetter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;

/*
 * Text on a painter that draws with shaders. BoxGlyphs sets the runs: a driver that is no painting
 * library, whose shapes are four bytes each. TestShaderPainter keeps what its package's hooks are handed.
 */

beforeEach(function () {
    (new PaintingServiceProvider(test()->app))->register();
    (new BoxGlyphsServiceProvider(test()->app))->register();
});

/** A font shader in the test painter's own language, for the encoding it says it reads. */
function fontShader(string $set, string $reads = 'boxes'): ShaderSet
{
    return new ShaderSet($set, new Shader('glyph', null, [
        new ShaderSource('test-language', ShaderStage::VERTEX, "vertex:{$set}"),
        new ShaderSource('test-language', ShaderStage::FRAGMENT, "fragment:{$set}"),
    ], [], $reads));
}

/** A shader painter prepared offscreen, 100 by 80, that holds the sets given. */
function glyphPainter(ShaderSet ...$sets): TestShaderPainter
{
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->data_side = 4096;
    $painter->uploads_spans = true;
    $painter->writes_buffers = true;

    foreach ($sets as $set) {
        $painter->load($set);
    }

    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->calls = [];

    return $painter;
}

function boxRun(string $text, float $size = 16.0): BoxRun
{
    return new BoxRun($text, new FontSource('/boxes'), $size);
}

/** Draws in one frame, and answers the painter's draws in it. */
function inFrame(TestShaderPainter $painter, Closure $draw): array
{
    $painter->calls = [];
    $painter->begin();
    $draw($painter);
    $painter->end();

    return $painter->draws();
}

function glyphWarnings(): array
{
    return array_values(array_filter(
        array_column(test()->app->make('log')->warnings, 'message'),
        fn (string $message) => str_contains($message, 'drew no text'),
    ));
}

it('draws a run with its font shader, an instance a glyph, from the shapes its driver supplies', function () {
    $painter = glyphPainter(fontShader('boxes'));

    [$draw] = inFrame($painter, fn ($p) => $p->glyphs(boxRun('0 1', 32.0), 10.0, 50.0, 0x80 << 24 | 0xFF0000));
    $values = array_map(fn (float $f) => round($f, 4), array_values(unpack('g16', $draw->values)));
    $mesh = $painter->hooks('makeMesh')[0];

    expect($draw->program->program)->toBe('vertex:boxes')
        ->and($draw->strip)->toBeTrue()
        ->and([$draw->count, $draw->instances])->toBe([4, 2])
        ->and($draw->layout->step)->toBe(VertexStep::INSTANCE)
        ->and($draw->layout->stride)->toBe(32)
        ->and(strlen($draw->values))->toBe(GlyphBlock::size())
        // 100 by 80 with y up; a unit is a sixteenth of 32 pixels; at (10, 50); half of red, premultiplied.
        ->and($values)->toBe([0.02, -0.025, -1.0, 1.0, 2.0, 0.0, 0.0, 2.0, 10.0, 50.0, 0.0, 0.0, 0.502, 0.0, 0.0, 0.502])
        ->and(strlen($mesh['data']))->toBe(64)
        ->and(array_values(unpack('g6', $mesh['data'], 32)))->toBe([32.0, 0.0, 0.0, -16.0, 16.0, 0.0])
        ->and($painter->hooks('makeData'))->toHaveCount(1)
        ->and(glyphWarnings())->toBe([]);
});

it('uploads a run once, and nothing more as it moves, grows, turns or changes color', function () {
    $painter = glyphPainter(fontShader('boxes'));
    $run = boxRun('01');
    inFrame($painter, fn ($p) => $p->glyphs($run, 10.0, 30.0, 0xFF << 24));

    $draws = inFrame($painter, function ($p) use ($run): void {
        $p->glyphs($run, 10.37, 30.0, 0xFF << 24);
        $p->transform(new Matrix(1.5, 0.0, 0.0, 1.5, 0.0, 0.0));
        $p->glyphs($run, -40.0, 30.0, 0xFF << 24 | 0x00FF00);
        $p->transform(new Matrix(0.8, 0.6, -0.6, 0.8, 0.0, 0.0));
        $p->glyphs($run, 10.0, 30.0, 0xFF << 24);
    });

    expect($draws)->toHaveCount(3)
        ->and($painter->hooks('makeMesh'))->toBe([])
        ->and($painter->hooks('makeData'))->toBe([])
        ->and($painter->hooks('writeData'))->toBe([])
        ->and($painter->hooks('makeTexture'))->toBe([]);

    // A window resized prepares the painter again: what the run is drawn from is still there.
    $painter->prepare(new SurfaceGeometry(200, 160));
    inFrame($painter, fn ($p) => $p->glyphs($run, 10.0, 30.0, 0xFF << 24));

    expect($painter->hooks('makeMesh'))->toBe([])
        ->and($painter->hooks('makeData'))->toBe([]);
});

it('writes only the rows of a page that were written into since, a row begun before among them', function () {
    $painter = glyphPainter(fontShader('boxes'));
    $page = new GlyphPage(4096, DataFormat::UBYTE_4, 8, 16);
    $driver = new class($page) extends BoxGlyphs {
        public function __construct(private GlyphPage $own)
        {
            parent::__construct();
        }

        public function shapes(Surface\Contracts\Drawing\Commands\GlyphRun $run): ?Surface\Contracts\Fonts\ShapedGlyphs
        {
            $this->own->fill((int) $run->text());

            return new Surface\Contracts\Fonts\ShapedGlyphs('boxes', 16.0, [new Surface\Contracts\Fonts\ShapedPart($this->own, str_repeat("\0", 32))]);
        }
    };
    test()->app->make(TextSettingManager::class)->extend('boxes', fn () => $driver);

    inFrame($painter, fn ($p) => $p->glyphs(boxRun('19'), 0.0, 0.0, 0xFF << 24));
    $made = $painter->hooks('makeData');
    inFrame($painter, fn ($p) => $p->glyphs(boxRun('33'), 0.0, 0.0, 0xFF << 24));
    $written = $painter->hooks('writeData');

    expect($made)->toHaveCount(1)
        ->and([$made[0]['width'], $made[0]['height']])->toBe([8, 16])
        ->and($made[0]['bytes'])->toEqual(new MemorySpan(4096, 512))
        ->and($written)->toHaveCount(1)
        ->and($written[0]['bytes'])->toEqual(new MemorySpan(4096 + (2 * 32), 3 * 32))
        ->and([$written[0]['row'], $written[0]['rows']])->toBe([2, 3]);

    // Filled no further, it is not written again. Filled further in the row it ends in, that row is.
    inFrame($painter, fn ($p) => $p->glyphs(boxRun('33'), 0.0, 0.0, 0xFF << 24));
    expect($painter->hooks('writeData'))->toBe([]);

    inFrame($painter, fn ($p) => $p->glyphs(boxRun('34'), 0.0, 0.0, 0xFF << 24));
    $written = $painter->hooks('writeData');
    expect([$written[0]['row'], $written[0]['rows']])->toBe([4, 1]);
});

it('uses an application\'s font shader in place of the driver\'s, and the driver\'s where it has none', function () {
    test()->app->registerInstance('event-loop', testLoop());
    test()->app['config']['painting.default'] = 'shaded';
    test()->app['config']['painting.text'] = 'boxes';
    test()->app->make(TextSettingManager::class)->extend('boxes', fn () => new BoxGlyphs('test-language'));
    $sets = test()->app->make(Surface\Painting\Shading\ShaderSetRepository::class);
    $sets->register(fontShader('ours'));
    $sets->register(TestShaderSets::everyRole());

    $program = function (array $named): string {
        $bridge = new TestShaderPaintingBridge(test()->app);
        test()->app->registerInstance('painting-bridge:shaded', $bridge);
        test()->app['config']['painting.shaders'] = $named;
        Painting::make(test()->app);
        $routed = Painting::painter('main', PaintingRoute::INLINE);

        /** @var TestShaderPainter $painter */
        $painter = $bridge->painter('main');
        $painter->data_side = 4096;
        $painter->uploads_spans = true;
        $routed->prepare(new SurfaceGeometry(64, 48));
        [$draw] = inFrame($painter, fn ($p) => $p->glyphs(boxRun('0'), 0.0, 16.0, 0xFF << 24));
        Painting::close();

        return $draw->program->program;
    };

    expect($program(['roles' => 'whole', 'ours' => 'whole']))->toBe('vertex:ours')
        ->and($program(['roles' => 'whole']))->toContain('layout(std140, set = 0, binding = 0) uniform Glyphs');
});

it('draws a gradient only where the glyphs have ink, and nothing at all where there is none', function () {
    $painter = glyphPainter(TestShaderSets::everyRole(), fontShader('boxes'));
    $gradient = new LinearGradient(0.0, 0.0, 0.0, 80.0, [new ColorStop(0.0, 0xFF << 24), new ColorStop(1.0, 0xFF << 24 | 0xFFFFFF)], Spread::PAD);

    $draws = inFrame($painter, fn ($p) => $p->glyphs(boxRun('0'), 10.0, 30.0, $gradient));
    $programs = array_map(fn ($draw) => $draw->program->program, $draws);

    // The glyphs into one target, the gradient whole into another, kept by the first's alpha, then laid down.
    expect($programs)->toBe(['vertex:boxes', 'vertex:linear-gradient', 'vertex:image', 'vertex:image'])
        ->and([$draws[2]->color_source, $draws[2]->color_target, $draws[2]->alpha_source, $draws[2]->alpha_target])
        ->toBe([BlendFactor::ZERO, BlendFactor::SRC_ALPHA, BlendFactor::ZERO, BlendFactor::SRC_ALPHA])
        ->and($draws[3]->color_target)->toBe(BlendFactor::ONE_MINUS_SRC_ALPHA)
        ->and($painter->secondTargetDepth())->toBe(0);

    expect(inFrame($painter, fn ($p) => $p->glyphs(boxRun('   '), 10.0, 30.0, $gradient)))->toBe([])
        ->and($painter->secondTargetDepth())->toBe(0)
        ->and(glyphWarnings())->toBe([]);
});

it('draws no text, and says why once, when something it needs is not there', function (Closure $arrange, string $why) {
    $painter = $arrange();
    $run = ($why === 'setter') ? new TestSetLine('Ham', new FontSource('/fonts/body.ttf'), 16.0) : boxRun('01');
    $said = match ($why) {
        'setter' => 'no package added a text setting driver [test] that supplies the shapes of its glyphs',
        'shader' => 'no shader set it holds has a shader that reads glyphs written as [boxes] and compiled',
        'shapes' => '[boxes] gave no shapes for a run it set',
        'data' => 'its library could not upload the shapes of its glyphs',
    };

    $draws = inFrame($painter, function ($p) use ($run): void {
        $p->glyphs($run, 0.0, 16.0, 0xFF << 24);
        $p->glyphs($run, 0.0, 40.0, 0xFF << 24);
    });

    expect($draws)->toBe([])
        ->and(glyphWarnings())->toHaveCount(1)
        ->and(glyphWarnings()[0])->toContain($said);
})->with([
    'no driver of the library\'s name' => [fn () => glyphPainter(fontShader('boxes')), 'setter'],
    'a driver that supplies no shapes' => [function () {
        test()->app->make(TextSettingManager::class)->extend('test', fn () => new TestTextSetter());

        return glyphPainter(fontShader('boxes'));
    }, 'setter'],
    'no font shader' => [fn () => glyphPainter(TestShaderSets::everyRole()), 'shader'],
    'a font shader for another encoding' => [fn () => glyphPainter(fontShader('others', 'others')), 'shader'],
    'a run the library refuses' => [function () {
        test()->app->make(TextSettingManager::class)->extend('boxes', fn () => new class extends BoxGlyphs {
            public function shapes(Surface\Contracts\Drawing\Commands\GlyphRun $run): ?Surface\Contracts\Fonts\ShapedGlyphs
            {
                return null;
            }
        });

        return glyphPainter(fontShader('boxes'));
    }, 'shapes'],
    'a painting library that reads no data' => [function () {
        $painter = glyphPainter(fontShader('boxes'));
        $painter->data_side = 0;

        return $painter;
    }, 'data'],
]);

it('lets the shapes of a run go with the run, and all of them with the painter', function () {
    $painter = glyphPainter(fontShader('boxes'));
    $run = boxRun('01');
    inFrame($painter, fn ($p) => $p->glyphs($run, 0.0, 16.0, 0xFF << 24));
    unset($run);
    inFrame($painter, fn ($p) => null);

    expect($painter->hooks('freeMesh'))->toHaveCount(1)
        ->and($painter->hooks('freeData'))->toBe([]);

    $painter->calls = [];
    $painter->release();
    expect($painter->hooks('freeData'))->toHaveCount(1);
});

it('has the driver\'s providers registered on the painting side, or those of a painting library that sets text', function () {
    $bridge = TestShaderPaintingBridge::class;
    expect(PaintingWorkerHost::textProviders(test()->app, $bridge))->toBe([]);

    test()->app['config']['painting.text'] = 'boxes';
    expect(PaintingWorkerHost::textProviders(test()->app, $bridge))->toBe([BoxGlyphsServiceProvider::class]);

    test()->app['config']['painting.text'] = 'nobody';
    expect(PaintingWorkerHost::textProviders(test()->app, $bridge))->toBe([]);
});

it('loads a set made from every role there is, as it did before there were font shaders', function () {
    $painter = glyphPainter(TestShaderSets::everyRole());

    expect(array_map(fn (ShaderRole $role) => $role->value, ShaderRole::cases()))
        ->toBe(['coverage', 'solid', 'linear-gradient', 'radial-gradient', 'image', 'mask'])
        ->and($painter->lacking())->toBe([])
        ->and(TestShaderSets::everyRole()->reading('boxes'))->toBeNull();
});
