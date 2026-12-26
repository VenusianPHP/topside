<?php

use Surface\Drawing\PathBuilder;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\ShaderSurface;
use Surface\Painting\Shading\ShaderDraw;
use Surface\Painting\Shading\PaintBlock;
use Surface\Painting\PaintingServiceProvider;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\VertexStep;
use Surface\Contracts\Painting\Shading\BlendFactor;
use Surface\Contracts\Painting\Shading\StencilMode;
use Surface\Contracts\Painting\Shading\VertexFormat;
use Surface\Contracts\Painting\Shading\VertexLayout;
use Surface\Contracts\Painting\Shading\VertexAttribute;
use Surface\Painting\Testing\MemoryImage;
use Surface\Painting\Testing\RoleShaders;
use Venusian\Topside\Tests\Fixtures\Fonts\TestSetLine;
use Venusian\Topside\Tests\Fixtures\Painting\TestTextPainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestTextPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;

/*
 * Each test does what an application does: a painter that takes shaders is handed a set, prepared,
 * and drawn on with the fifteen commands or with its own shaders.
 *
 * TestShaderPainter calls no graphics language: each hook keeps what it was handed. No window is
 * opened; the test window bridge only counts, and its handle is a made-up number.
 */

function shaderPainter(): TestShaderPainter
{
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    return $bridge->painter('shaded');
}

/**
 * A shader painter prepared offscreen, 100 by 80, holding a shader for every role.
 */
function readyShaderPainter(): TestShaderPainter
{
    $painter = shaderPainter();
    $painter->load(TestShaderSets::everyRole());
    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->calls = [];

    return $painter;
}

/**
 * @return array{0: float, 1: float, 2: float, 3: float}
 */
function vertex(ShaderDraw $draw, int $index): array
{
    return array_values(unpack('g4', $draw->vertices, $index * 16));
}

function fourFloats(string $values, int $offset): array
{
    return array_map(fn (float $f) => round($f, 4), array_values(unpack('g4', $values, $offset)));
}

it('compiles a set taken before it is prepared as it is prepared, and a lazy one as a draw needs it', function () {
    $painter = shaderPainter();
    $whole = TestShaderSets::only('whole', [ShaderRole::COVERAGE, ShaderRole::SOLID]);
    $lazy = TestShaderSets::only('lazy', [ShaderRole::IMAGE]);

    expect($painter->load($whole))->toBeTrue()
        ->and($painter->lazily($lazy))->toBeTrue()
        ->and($painter->hooks('compileShader'))->toBeEmpty()
        ->and($painter->lacking())->toBe([ShaderRole::LINEAR_GRADIENT, ShaderRole::RADIAL_GRADIENT, ShaderRole::MASK]);

    $painter->prepare(new SurfaceGeometry(100, 80));

    expect($painter->hooks('compileShader'))->toHaveCount(2)
        ->and($painter->unloaded($whole))->toBe([])
        ->and($painter->unloaded($lazy))->toBe(['image']);

    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000);
    $buffer->finish();
    $painter->render($buffer);

    expect($painter->unloaded($lazy))->toBe(['image']);

    $image = new MemoryImage(4, 4, PixelFormat::ARGB8888, new PixelMemory(0x9000, 16));
    $second = new CommandBuffer();
    $second->drawImage($image, new Rect(0.0, 0.0, 4.0, 4.0), new Rect(0.0, 0.0, 8.0, 8.0));
    $second->finish();
    $painter->render($second);

    expect($painter->unloaded($lazy))->toBe([])
        ->and($painter->hooks('compileShader'))->toHaveCount(3);
});

it('loads one shader at a time, and refuses to before it is prepared', function () {
    $painter = shaderPainter();
    $set = TestShaderSets::everyRole();

    expect($painter->loadOne($set, 'solid'))->toBeFalse()
        ->and(test()->app->make('log')->logged('did not load shader [solid]: it is not prepared'))->toBeTrue();

    $painter->prepare(new SurfaceGeometry(100, 80));

    expect($painter->loadOne($set, 'solid'))->toBeTrue()
        ->and($painter->unloaded($set))->toHaveCount(6)
        ->and($painter->loadOne($set, 'coverage'))->toBeTrue()
        ->and($painter->unloaded($set))->toHaveCount(5)
        ->and($painter->loadOne($set, 'missing'))->toBeFalse();
});

it('draws nothing for a role no set it holds fills, and logs it once', function () {
    $painter = shaderPainter();
    $painter->load(TestShaderSets::only('fills', [ShaderRole::COVERAGE]));
    $painter->prepare(new SurfaceGeometry(100, 80));

    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000);
    $buffer->fillRect(10.0, 10.0, 10.0, 10.0, 0xFF << 24 | 0x00FF00);
    $buffer->finish();

    expect($painter->render($buffer))->toBeTrue()
        ->and($painter->draws())->toBeEmpty()
        ->and(array_filter(test()->app->make('log')->warnings, fn (array $w) => str_contains($w['message'], 'needs a [solid] shader')))->toHaveCount(1);
});

it('falls back to an earlier set\'s shader for a role when the last one taken does not compile', function () {
    $painter = shaderPainter();
    $painter->refused = ['broken'];
    $painter->load(TestShaderSets::everyRole('first'));
    expect($painter->load(TestShaderSets::only('second', [ShaderRole::SOLID], 'broken')))->toBeTrue();

    $painter->prepare(new SurfaceGeometry(100, 80));
    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000);
    $buffer->finish();
    $painter->render($buffer);

    expect($painter->draws())->toHaveCount(1)
        ->and($painter->draws()[0]->program->program)->toBe('vertex:solid')
        ->and(test()->app->make('log')->logged('could not use shader [solid] of set [second] in [test-language]'))->toBeTrue();
});

it('fills a rectangle as two triangles in pixels with the solid role, premultiplied, over the target', function () {
    $painter = readyShaderPainter();
    $buffer = new CommandBuffer();
    $buffer->transform(new Matrix(2.0, 0.0, 0.0, 2.0, 0.0, 0.0));
    $buffer->fillRect(5.0, 5.0, 10.0, 10.0, 0x80 << 24 | 0xFF0000);
    $buffer->finish();

    expect($painter->render($buffer))->toBeTrue();

    [$draw] = $painter->draws();

    expect($draw->program->program)->toBe('vertex:solid')
        ->and($draw->count)->toBe(6)
        ->and($draw->stencil)->toBe(StencilMode::NONE)
        ->and($draw->strip)->toBeFalse()
        ->and(vertex($draw, 0))->toBe([10.0, 10.0, 5.0, 5.0])
        ->and(vertex($draw, 2))->toBe([30.0, 30.0, 15.0, 15.0])
        ->and(strlen($draw->values))->toBe(PaintBlock::size())
        ->and(fourFloats($draw->values, 0))->toBe([0.02, -0.025, -1.0, 1.0])
        ->and(fourFloats($draw->values, 48))->toBe([0.502, 0.0, 0.0, 0.502])
        ->and([$draw->color_source, $draw->color_target])->toBe([BlendFactor::ONE, BlendFactor::ONE_MINUS_SRC_ALPHA])
        ->and($draw->scissor)->toEqual(new Rect(0.0, 0.0, 100.0, 80.0));

    $begin = $painter->hooks('beginPass');
    expect($begin)->toHaveCount(1)
        ->and($begin[0]['clear'])->toEqual([new Rect(0.0, 0.0, 100.0, 80.0)])
        ->and($painter->hooks('endPass'))->toHaveCount(1)
        ->and($painter->hooks('readInto'))->toHaveCount(1)
        ->and($painter->hooks('readInto')[0]['memory'])->toBe($painter->memory());
});

it('marks a path\'s fan in the stencil by its rule, then covers its bounds where it is marked', function () {
    $painter = readyShaderPainter();
    $square = (new PathBuilder())->rect(10.0, 10.0, 20.0, 20.0)->path();
    $gradient = new LinearGradient(0.0, 0.0, 100.0, 0.0, [new ColorStop(0.0, 0xFF << 24), new ColorStop(1.0, 0xFF << 24 | 0xFFFFFF)]);
    $buffer = new CommandBuffer();
    $buffer->fill($square, $gradient, FillRule::EVEN_ODD);
    $buffer->fill($square, 0xFF << 24 | 0x00FF00);
    $buffer->finish();
    $painter->render($buffer);

    [$mark, $cover, $mark_again, $cover_again] = $painter->draws();

    expect($mark->program->program)->toBe('vertex:coverage')
        ->and($mark->stencil)->toBe(StencilMode::EVEN_ODD)
        ->and($mark->writes_color)->toBeFalse()
        ->and($mark->count)->toBe(6)
        ->and($cover->program->program)->toBe('vertex:linear-gradient')
        ->and($cover->stencil)->toBe(StencilMode::COVER)
        ->and(vertex($cover, 0))->toBe([10.0, 10.0, 10.0, 10.0])
        ->and(vertex($cover, 2))->toBe([30.0, 30.0, 30.0, 30.0])
        ->and(fourFloats($cover->values, 64))->toBe([0.0, 0.0, 100.0, 0.0])
        ->and(unpack('V', $cover->values, 96)[1])->toBe(2)
        ->and($mark_again->stencil)->toBe(StencilMode::NON_ZERO)
        ->and($cover_again->program->program)->toBe('vertex:solid');
});

it('strokes a line as polygons that all wind one way, filled by the non-zero rule', function () {
    $painter = readyShaderPainter();
    $line = (new PathBuilder())->moveTo(10.0, 10.0)->lineTo(50.0, 10.0)->lineTo(50.0, 50.0)->path();
    $buffer = new CommandBuffer();
    $buffer->stroke($line, new Stroke(4.0, StrokeCap::SQUARE), 0xFF << 24 | 0x0000FF);
    $buffer->finish();
    $painter->render($buffer);

    [$mark, $cover] = $painter->draws();

    // two segments, a miter join and two square caps: five quadrilaterals, two triangles each
    expect($mark->stencil)->toBe(StencilMode::NON_ZERO)
        ->and($mark->count)->toBe(30)
        ->and(vertex($cover, 0))->toBe([8.0, 8.0, 8.0, 8.0])
        ->and(vertex($cover, 2))->toBe([52.0, 52.0, 52.0, 52.0]);
});

it('clears and clips a partial repaint to the bounds of what changed', function () {
    $painter = readyShaderPainter();
    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24 | 0x336699);
    $buffer->finish();
    $painter->render($buffer, new Rect(10.5, 10.0, 5.0, 5.0), new Rect(40.0, 30.0, 5.0, 5.0));

    expect($painter->hooks('beginPass')[0]['clear'])->toEqual([new Rect(10.0, 10.0, 35.0, 25.0)])
        ->and($painter->repainted())->toEqual([new Rect(10.0, 10.0, 35.0, 25.0)])
        ->and($painter->draws()[0]->scissor)->toEqual(new Rect(10.0, 10.0, 35.0, 25.0))
        ->and($painter->hooks('readInto')[0]['areas'])->toEqual([new Rect(10.0, 10.0, 35.0, 25.0)]);
});

it('draws a layer into a second target and lays it down with the image role, its opacity and blend', function () {
    $painter = readyShaderPainter();
    $buffer = new CommandBuffer();
    $buffer->beginLayer(0.5, BlendMode::SCREEN);
    $buffer->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000);
    $buffer->endLayer();
    $buffer->finish();
    $painter->render($buffer);

    $passes = $painter->hooks('beginPass');
    [$inside, $laid] = $painter->draws();

    expect($painter->hooks('makeOffscreen'))->toHaveCount(1)
        ->and($passes)->toHaveCount(3)
        ->and($passes[1]['target']->target)->toBe('offscreen')
        ->and($passes[1]['clear'])->toEqual([new Rect(0.0, 0.0, 100.0, 80.0)])
        ->and($passes[2]['target']->target)->toBe('frame')
        ->and($passes[2]['clear'])->toBe([])
        ->and($laid->program->program)->toBe('vertex:image')
        ->and($laid->textures[1][0])->toBe($passes[1]['target'])
        ->and(fourFloats($laid->values, 80)[2])->toBe(0.5)
        ->and($laid->color_target)->toBe(BlendFactor::ONE_MINUS_SRC_COLOR);

    $painter->calls = [];
    $painter->render($buffer, new Rect(0.0, 0.0, 10.0, 10.0));

    expect($painter->hooks('makeOffscreen'))->toBeEmpty();
});

it('clears a layer opened inside another before either is drawn into, and lays down nothing for a layer left empty', function () {
    $painter = readyShaderPainter();
    $buffer = new CommandBuffer();
    $buffer->beginLayer(0.5);
    $buffer->beginLayer(1.0);
    $buffer->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000);
    $buffer->endLayer();
    $buffer->endLayer();
    $buffer->beginLayer(0.5);
    $buffer->endLayer();
    $buffer->finish();
    $painter->render($buffer);

    $first_passes = [];

    foreach ($painter->hooks('beginPass') as $pass) {
        if ($pass['target']->target === 'offscreen') {
            $first_passes[$pass['target']->id] ??= $pass['clear'];
        }
    }

    // The inner fill, the inner layer laid into the outer one, the outer one laid onto the frame.
    expect($painter->hooks('makeOffscreen'))->toHaveCount(2)
        ->and($first_passes)->toHaveCount(2)
        ->and(array_values($first_passes))->each->toEqual([new Rect(0.0, 0.0, 100.0, 80.0)])
        ->and($painter->draws())->toHaveCount(3);
});

it('clips to a path through a second target laid down where the path marks the stencil', function () {
    $painter = readyShaderPainter();
    $painter->bottom_up = true;
    $circle = (new PathBuilder())->ellipse(50.0, 40.0, 20.0, 20.0)->path();
    $buffer = new CommandBuffer();
    $buffer->save();
    $buffer->clipPath($circle, FillRule::EVEN_ODD);
    $buffer->paint(0xFF << 24 | 0xFF0000);
    $buffer->restore();
    $buffer->finish();
    $painter->render($buffer);

    [$inside, $mark, $laid] = $painter->draws();

    expect($inside->scissor)->toEqual(new Rect(30.0, 20.0, 40.0, 40.0))
        ->and($mark->stencil)->toBe(StencilMode::EVEN_ODD)
        ->and($laid->stencil)->toBe(StencilMode::COVER)
        ->and($laid->program->program)->toBe('vertex:image')
        ->and(unpack('V2', $laid->values, 96)[2])->toBe(1);
});

it('draws a solid colour through a mask in one draw, and any other source through a second target', function () {
    $painter = readyShaderPainter();
    $mask = new MemoryImage(8, 8, PixelFormat::ARGB8888, new PixelMemory(0x9000, 32));
    $gradient = new LinearGradient(0.0, 0.0, 8.0, 0.0, [new ColorStop(0.0, 0xFF << 24), new ColorStop(1.0, 0xFF << 24 | 0xFFFFFF)]);
    $buffer = new CommandBuffer();
    $buffer->mask($mask, 4.0, 4.0, 0xFF << 24 | 0x00FF00);
    $buffer->mask($mask, 20.0, 4.0, $gradient);
    $buffer->finish();
    $painter->render($buffer);

    [$solid, $source, $kept, $laid] = $painter->draws();

    expect($solid->program->program)->toBe('vertex:mask')
        ->and(fourFloats($solid->values, 48))->toBe([0.0, 1.0, 0.0, 1.0])
        ->and($source->program->program)->toBe('vertex:linear-gradient')
        ->and($kept->program->program)->toBe('vertex:mask')
        ->and([$kept->color_source, $kept->color_target])->toBe([BlendFactor::ZERO, BlendFactor::SRC_ALPHA])
        ->and($laid->program->program)->toBe('vertex:image')
        ->and($painter->hooks('makeTexture'))->toHaveCount(1);
});

it('draws a blend mode it has no factors for as normal, and logs it once', function () {
    $painter = readyShaderPainter();
    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000, BlendMode::MULTIPLY);
    $buffer->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000, BlendMode::MULTIPLY);
    $buffer->finish();
    $painter->render($buffer);

    expect($painter->draws()[0]->color_target)->toBe(BlendFactor::ONE_MINUS_SRC_ALPHA)
        ->and(array_filter(test()->app->make('log')->warnings, fn (array $w) => str_contains($w['message'], 'blend mode [MULTIPLY]')))->toHaveCount(1);
});

it('prepares on a surface\'s handle, shows each frame there, and is made again when the surface changes', function () {
    $painter = shaderPainter();
    $painter->load(TestShaderSets::everyRole());
    $windows = new TestWindowBridge(test()->app);
    $windows->bringOnline();

    /** @var TestWindow $window */
    $window = $windows->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 2.0);
    $window->backing = new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x5150));
    $window->queueSurface($surface = new ShaderSurface('vulkan'))->stage();

    expect($painter->prepareOn($surface))->toBeTrue()
        ->and($painter->memory())->toBeNull()
        ->and($painter->surface())->toBe($surface)
        ->and($painter->hooks('makeTarget')[0]['handle'])->toEqual(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x5150))
        ->and($painter->hooks('makeTarget')[0]['api'])->toBe('vulkan');

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24);
    $buffer->finish();
    $painter->render($buffer);

    expect($painter->hooks('show'))->toHaveCount(1)
        ->and($painter->hooks('readInto'))->toBeEmpty();

    $window->measured = new SurfaceGeometry(640, 480, 2.0);
    $window->refresh();
    $painter->calls = [];
    $painter->render($buffer, new Rect(0.0, 0.0, 4.0, 4.0));

    expect($painter->hooks('makeTarget')[0]['width'])->toBe(640)
        ->and($painter->hooks('freeFrameTarget'))->toHaveCount(1)
        ->and($painter->repainted())->toEqual([new Rect(0.0, 0.0, 640.0, 480.0)]);
});

it('refuses a pixel surface and a surface that is not attached, and leaves itself as it was', function () {
    $painter = shaderPainter();

    expect($painter->prepareOn(new ShaderSurface()))->toBeFalse()
        ->and(test()->app->make('log')->logged('was not prepared on a surface: it is not attached'))->toBeTrue();

    $windows = new TestWindowBridge(test()->app);
    $windows->bringOnline();
    /** @var TestWindow $window */
    $window = $windows->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 1.0);
    $window->backing = new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x5150));
    $window->queueSurface($pixels = new PixelSurface())->stage();

    expect($painter->prepareOn($pixels))->toBeFalse()
        ->and(test()->app->make('log')->logged('its host shows pixels it is handed'))->toBeTrue()
        ->and($painter->status())->toBe(PaintingStatus::UNPREPARED);
});

it('draws a mesh of its own instances with a shader that has no role, and refuses a layout that does not fit', function () {
    $painter = readyShaderPainter();
    $layout = new VertexLayout(
        20,
        VertexStep::INSTANCE,
        new VertexAttribute(0, VertexFormat::FLOAT_4, 0),
        new VertexAttribute(1, VertexFormat::UINT, 16),
    );

    expect($painter->mesh(str_repeat("\0", 20), new VertexLayout(8, VertexStep::INSTANCE, new VertexAttribute(0, VertexFormat::FLOAT_4, 0))))->toBeNull()
        ->and($painter->mesh(str_repeat("\0", 30), $layout))->toBeNull();

    $mesh = $painter->mesh(str_repeat("\0", 40), $layout);

    expect($mesh->count())->toBe(2);

    $painter->begin();
    expect($painter->draw('glow', $mesh, 4, 2, 'values'))->toBeTrue()
        ->and($painter->draw('solid', $mesh, 4, 2))->toBeFalse()
        ->and($painter->draw('missing', null, 4))->toBeFalse();
    $painter->end();

    [$draw] = $painter->draws();

    expect($draw->program->program)->toBe('vertex:glow')
        ->and($draw->strip)->toBeTrue()
        ->and($draw->count)->toBe(4)
        ->and($draw->instances)->toBe(2)
        ->and($draw->layout)->toBe($layout)
        ->and($draw->values)->toBe('values');
});

it('captures the frame drawn so far and draws into an offscreen target of its own', function () {
    $painter = readyShaderPainter();
    $blurred = $painter->offscreen(50, 40);

    $painter->begin();
    $painter->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000);
    $backdrop = $painter->capture(new Rect(0.0, 0.0, 20.0, 20.0));
    $painter->into($blurred, fn () => $painter->draw('glow', null, 4, 1, '', [0 => $backdrop]));
    $painter->draw('glow', null, 4, 1, '', [0 => $blurred]);
    $painter->end();

    $copy = $painter->hooks('copyTarget')[0];
    $passes = $painter->hooks('beginPass');
    [, $blur, $over] = $painter->draws();

    expect($copy['from']->target)->toBe('frame')
        ->and($copy['into'])->toBe($backdrop->native)
        ->and($copy['areas'])->toEqual([new Rect(0.0, 0.0, 20.0, 20.0)])
        ->and($passes[1]['target'])->toBe($blurred->native)
        ->and($passes[1]['clear'])->toEqual([new Rect(0.0, 0.0, 50.0, 40.0)])
        ->and($blur->scissor)->toBeNull()
        ->and($blur->textures[0][0])->toBe($backdrop->native)
        ->and($passes[2]['target']->target)->toBe('frame')
        ->and($over->textures[0][0])->toBe($blurred->native);
});

it('frees what it made for a set, an image and the target as each is let go', function () {
    $painter = readyShaderPainter();
    $set = TestShaderSets::only('extra', [ShaderRole::IMAGE]);
    $painter->load($set);
    $image = new MemoryImage(4, 4, PixelFormat::ARGB8888, new PixelMemory(0x9000, 16));
    $buffer = new CommandBuffer();
    $buffer->drawImage($image, new Rect(0.0, 0.0, 4.0, 4.0), new Rect(0.0, 0.0, 4.0, 4.0));
    $buffer->finish();
    $painter->render($buffer);

    expect($painter->unload($set))->toBeTrue()
        ->and($painter->hooks('freeShader'))->toHaveCount(1);

    // The painter keeps the last buffer it rendered, and the buffer the image, until the next frame ends.
    unset($buffer, $image);
    $painter->calls = [];

    foreach ([1, 2] as $frame) {
        $empty = new CommandBuffer();
        $empty->finish();
        $painter->render($empty);
    }

    expect($painter->hooks('freeTexture'))->toHaveCount(1);

    $painter->release();

    expect($painter->hooks('freeFrameTarget'))->toHaveCount(1)
        ->and($painter->hooks('freeMemory'))->toHaveCount(1)
        ->and($painter->hooks('freeShader'))->toHaveCount(7)
        ->and($painter->lacking())->toBe([]);
});

it('fills every role with the reference shaders a package checks its scenes with', function () {
    $painter = shaderPainter();
    $painter->load(RoleShaders::set('test-language'));
    $painter->prepare(new SurfaceGeometry(100, 80));

    $compiled = $painter->hooks('compileShader');

    expect($painter->lacking())->toBe([])
        ->and($compiled)->toHaveCount(6)
        ->and($compiled[0]['vertex']->code)->toContain('uniform Paint', 'layout(location = 1) in vec2 coord')
        ->and($compiled[5]['fragment']->code)->toContain('uniform sampler2D image');
});

it('draws a run its text library set from a mask that library\'s painter makes, once for each way the run is drawn', function () {
    test()->app['config']['painting.text'] = 'test';
    $library = new TestTextPaintingBridge(test()->app);
    test()->app->registerInstance('painting-bridge:test', $library);
    $painter = readyShaderPainter();
    $line = new TestSetLine('Hamburgefonstiv', new FontSource('/fonts/body.ttf'), 16.0);

    $frame = function () use ($painter, $line): void {
        $painter->begin();
        $painter->glyphs($line, 10.0, 30.0, 0xFF << 24 | 0xFFCC00);
        $painter->glyphs($line, 10.0, 30.0, 0x80 << 24 | 0xFFFFFF);
        $painter->end();
    };
    $frame();

    /** @var TestTextPainter $text */
    $text = $library->painter('text of shaded');
    $uploads = $painter->hooks('makeTexture');
    [$first, $second] = $painter->draws();
    $drawn = array_values(array_filter($text->calls, fn (array $call) => ($call['op'] ?? '') === 'glyphs'));

    // The box the line measured (15 wide, 12 above its baseline and 4 below) with an em of 16 around
    // it, drawn from (10, 30) and cut to the 100 by 80 target: 0 to 41 across, 2 to 50 down.
    expect($library->online())->toBeTrue()
        ->and($uploads)->toHaveCount(1)
        ->and([$uploads[0]['image']->width(), $uploads[0]['image']->height()])->toBe([41, 48])
        ->and($uploads[0]['image']->memory()->address)->toBe($text->memory()->address)
        ->and($drawn)->toHaveCount(1)
        ->and($drawn[0]['source'])->toBe(0xFF << 24 | 0xFFFFFF)
        ->and($first->program->program)->toBe('vertex:mask')
        ->and($first->textures[1][0])->toBe($second->textures[1][0])
        ->and(array_slice(vertex($first, 0), 0, 2))->toBe([0.0, 2.0])
        ->and(array_slice(vertex($first, 2), 0, 2))->toBe([41.0, 50.0]);

    // The same frame again draws from the mask it has; a run drawn another way gets another.
    $painter->calls = [];
    $frame();
    expect($painter->hooks('makeTexture'))->toBe([]);

    $painter->begin();
    $painter->glyphs($line, 10.5, 30.0, 0xFF << 24 | 0xFFCC00);
    $painter->end();
    expect($painter->hooks('makeTexture'))->toHaveCount(1)
        ->and($painter->hooks('freeTexture'))->toBe([]);

    // The mask the last frame did not draw is freed as the next one begins.
    $painter->begin();
    $painter->end();
    expect($painter->hooks('freeTexture'))->toHaveCount(1);

    $painter->release();
    expect($library->online())->toBeFalse();
});

it('draws no text, and says why once, when no package registered the text library config names', function () {
    test()->app['config']['painting.text'] = 'test';
    $painter = readyShaderPainter();
    $line = new TestSetLine('Hamburgefonstiv', new FontSource('/fonts/body.ttf'), 16.0);

    $painter->begin();
    $painter->glyphs($line, 10.0, 30.0, 0xFF << 24 | 0xFFCC00);
    $painter->glyphs($line, 10.0, 50.0, 0xFF << 24 | 0xFFCC00);
    $painter->end();

    $said = array_filter(
        test()->app->make('log')->warnings,
        fn (array $warning) => str_contains($warning['message'], 'drew no text: config.painting.text names [test]'),
    );

    expect($painter->draws())->toBe([])
        ->and($said)->toHaveCount(1);
});
