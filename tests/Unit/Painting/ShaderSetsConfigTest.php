<?php

use Surface\Painting\Painting;
use Surface\Drawing\CommandBuffer;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Routing\PaintingWorkerHost;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Core\Bootstrap\ConnectPaintingShaders;
use Surface\Painting\Shading\ShaderSetRepository;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;

/*
 * As an application boots: a package registers its shader set, config.painting.shaders names it, the
 * boot check reads config, and each painter Painting hands out is given the sets named there.
 */

beforeEach(function () {
    (new PaintingServiceProvider(test()->app))->register();
    test()->app->registerInstance('event-loop', testLoop());
    test()->app['config']['painting.default'] = 'shaded';
});

afterEach(fn () => Painting::close());

it('stops the boot when config names a set no package registered, or a way to load it there is not', function () {
    test()->app->get(ShaderSetRepository::class)->register(TestShaderSets::everyRole());
    test()->app['config']['painting.shaders'] = ['roles' => 'whole', 'missing' => 'whole'];

    expect(fn () => (new ConnectPaintingShaders())->bootstrap(test()->app))
        ->toThrow(PaintingException::class, 'Shader set [missing] is named in config.painting.shaders, and no package registered it.');

    test()->app['config']['painting.shaders'] = ['roles' => 'eventually'];

    expect(fn () => (new ConnectPaintingShaders())->bootstrap(test()->app))
        ->toThrow(PaintingException::class, "it can be loaded 'whole' or 'lazily'");

    test()->app['config']['painting.shaders'] = ['roles' => 'lazily'];
    (new ConnectPaintingShaders())->bootstrap(test()->app);
});

it('hands each painter that takes shaders the sets config names, whole or lazily, and a painter that takes none nothing', function () {
    $sets = test()->app->get(ShaderSetRepository::class);
    $sets->register(TestShaderSets::everyRole());
    $sets->register(TestShaderSets::only('effects', [ShaderRole::IMAGE], ':effects'));
    test()->app['config']['painting.shaders'] = ['roles' => 'whole', 'effects' => 'lazily'];
    $bridge = new TestShaderPaintingBridge(test()->app);
    test()->app->registerInstance('painting-bridge:shaded', $bridge);

    $routed = Painting::painter('main', PaintingRoute::INLINE);

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('main');

    expect($painter->lacking())->toBe([])
        ->and($routed->prepare(new SurfaceGeometry(64, 48)))->toBeTrue()
        ->and($painter->unloaded($sets->set('roles')))->toBe([])
        ->and($painter->unloaded($sets->set('effects')))->toBe(['image']);

    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 8.0, 8.0, 0xFF << 24 | 0xFF0000);
    $buffer->finish();

    expect(testLoop()->await($routed->submit($buffer))->ok)->toBeTrue()
        ->and($painter->draws())->toHaveCount(1);

    Painting::close();
    test()->app->registerInstance('painting-bridge:shaded', new TestPaintingBridge(test()->app));
    Painting::make(test()->app);

    expect(Painting::painter('plain', PaintingRoute::INLINE)->prepare(new SurfaceGeometry(64, 48)))->toBeTrue()
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('carries a set to a thread or worker process as a string, and the painter there takes it', function () {
    $bridge = new TestShaderPaintingBridge(test()->app);
    $host = new PaintingWorkerHost($bridge);
    $set = TestShaderSets::everyRole();

    $reply = $host->handle(['cmd' => 'shaders', 'name' => 'main', 'set' => serialize($set), 'lazily' => true, 'seq' => 7]);

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('main');

    expect($reply)->toBe(['ok' => true, 'seq' => 7])
        ->and($painter->lacking())->toBe([])
        ->and($host->handle(['cmd' => 'shaders', 'name' => 'plain', 'set' => serialize(new stdClass()), 'lazily' => false, 'seq' => 8])['ok'])->toBeFalse();

    $host->handle(['cmd' => 'shutdown', 'seq' => 9]);
});
