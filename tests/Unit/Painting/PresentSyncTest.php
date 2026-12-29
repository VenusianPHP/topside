<?php

use Surface\Drawing\ShaderSurface;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\Shading\PresentSync;
use Surface\Contracts\Painting\Shading\SyncsFrames;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Routing\HeldPaintingWorker;
use Surface\Painting\Routing\PaintingWorkerHost;

/*
 * Whether a frame a painter shows on a surface waits for the display. No test in this file opens a
 * window on screen, and the painters call no graphics language: each keeps what its hooks were
 * handed, and is told which ways of showing a frame its library has.
 */

/**
 * @return array{0: TestWindow, 1: ShaderSurface}
 */
function syncSurface(): array
{
    $windows = new TestWindowBridge(test()->app);
    $windows->bringOnline();

    /** @var TestWindow $window */
    $window = $windows->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 2.0);
    $window->backing = new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_VIEW, 0x5150));
    $window->queueSurface($surface = new ShaderSurface())->stage();

    return [$window, $surface];
}

/**
 * A shader painter, not yet prepared, whose library has these ways of showing a frame beside synced.
 *
 * @param list<PresentSync> $has
 */
function syncPainter(array $has = []): TestShaderPainter
{
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    $painter->syncs = $has;

    return $painter;
}

function syncWarnings(): string
{
    return implode("\n", array_column(test()->app->make('log')->warnings, 'message'));
}

it('shows its frames synced, and asks nothing of its package, when config asks for nothing else', function () {
    [, $surface] = syncSurface();
    $painter = syncPainter();

    expect($painter)->toBeInstanceOf(SyncsFrames::class)
        ->and($painter->prepareOn($surface))->toBeTrue()
        ->and($painter->sync())->toBe(PresentSync::SYNCED)
        ->and($painter->hooks('applySync'))->toBe([])
        ->and(syncWarnings())->toBe('');
});

it('takes another way its library has, and keeps the one it had for a way its library has not', function () {
    [, $surface] = syncSurface();
    $painter = syncPainter([PresentSync::IMMEDIATE]);
    $painter->prepareOn($surface);

    expect($painter->setSync(PresentSync::IMMEDIATE))->toBeTrue()
        ->and($painter->sync())->toBe(PresentSync::IMMEDIATE)
        ->and($painter->setSync(PresentSync::LATEST))->toBeFalse()
        ->and($painter->sync())->toBe(PresentSync::IMMEDIATE)
        ->and(array_column($painter->hooks('applySync'), 'sync'))->toBe([PresentSync::IMMEDIATE, PresentSync::LATEST])
        ->and(syncWarnings())->toContain('still shows its frames [immediate], not [latest]: its library or its surface has not that way');
});

it('takes the way it already has with nothing asked of its library, even one that has no other way', function () {
    [, $surface] = syncSurface();
    $painter = syncPainter();
    $painter->prepareOn($surface);

    expect($painter->setSync(PresentSync::SYNCED))->toBeTrue()
        ->and($painter->hooks('applySync'))->toBe([])
        ->and(syncWarnings())->toBe('');
});

it('has no sync while it paints into memory', function () {
    $painter = syncPainter([PresentSync::IMMEDIATE]);
    $painter->prepare(new SurfaceGeometry(100, 80));

    expect($painter->setSync(PresentSync::IMMEDIATE))->toBeFalse()
        ->and($painter->sync())->toBe(PresentSync::SYNCED)
        ->and($painter->hooks('applySync'))->toBe([])
        ->and(syncWarnings())->toContain('a painter that paints into memory shows nothing');
});

it('is asked for the way config names the first time it is prepared on a surface', function () {
    [, $surface] = syncSurface();
    test()->app['config']['painting.sync'] = 'immediate';
    $painter = syncPainter([PresentSync::IMMEDIATE]);

    expect($painter->prepareOn($surface))->toBeTrue()
        ->and($painter->sync())->toBe(PresentSync::IMMEDIATE)
        ->and(array_column($painter->hooks('applySync'), 'sync'))->toBe([PresentSync::IMMEDIATE]);
});

it('stays synced, and logs why, when config names a way its library has not', function () {
    [, $surface] = syncSurface();
    test()->app['config']['painting.sync'] = 'latest';
    $painter = syncPainter();

    expect($painter->prepareOn($surface))->toBeTrue()
        ->and($painter->sync())->toBe(PresentSync::SYNCED)
        ->and(syncWarnings())->toContain('still shows its frames [synced], not [latest]');
});

it('sets its way again on a surface it is prepared on again, since what was set may have been made anew', function () {
    [$window, $surface] = syncSurface();
    $painter = syncPainter([PresentSync::IMMEDIATE]);
    $painter->prepareOn($surface);
    $painter->setSync(PresentSync::IMMEDIATE);
    $painter->calls = [];

    $window->measured = new SurfaceGeometry(640, 480, 2.0);
    $window->refresh();
    $painter->prepareOn($surface);

    expect(array_column($painter->hooks('applySync'), 'sync'))->toBe([PresentSync::IMMEDIATE])
        ->and($painter->sync())->toBe(PresentSync::IMMEDIATE);
});

it('asks a routed painter by promise, and says the new way only once the painter took it', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $taking = $routed->syncing(PresentSync::IMMEDIATE);

    expect($worker->synced)->toBe([PresentSync::IMMEDIATE])
        ->and($taking->settled())->toBeFalse()
        ->and($routed->sync())->toBe(PresentSync::SYNCED);

    $worker->letGo('syncing', true);

    expect($loop->await($taking))->toBeTrue()
        ->and($routed->sync())->toBe(PresentSync::IMMEDIATE);

    $refused = $routed->syncing(PresentSync::LATEST);
    $worker->letGo('syncing', false);

    expect($loop->await($refused))->toBeFalse()
        ->and($routed->sync())->toBe(PresentSync::IMMEDIATE);
});

it('reaches the painter where it runs, through the inline route', function () {
    [, $surface] = syncSurface();
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, testAutoload());
    $routed = $router->painter('shaded', $bridge, PaintingRoute::INLINE);

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    $painter->syncs = [PresentSync::IMMEDIATE];

    expect($routed->prepareOn($surface))->toBeTrue()
        ->and($loop->await($routed->syncing(PresentSync::IMMEDIATE)))->toBeTrue()
        ->and($painter->sync())->toBe(PresentSync::IMMEDIATE)
        ->and($loop->await($routed->syncing(PresentSync::LATEST)))->toBeFalse()
        ->and($routed->sync())->toBe(PresentSync::IMMEDIATE);

    $routed->release();
    $router->shutdown();
});

it('lets a routed painter read the way config asked of its painter, which it never asked for itself', function () {
    [, $surface] = syncSurface();
    test()->app['config']['painting.sync'] = 'immediate';
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, testAutoload());
    $routed = $router->painter('shaded', $bridge, PaintingRoute::INLINE);

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    $painter->syncs = [PresentSync::IMMEDIATE];

    expect($routed->sync())->toBe(PresentSync::SYNCED)
        ->and($routed->prepareOn($surface))->toBeTrue()
        ->and($routed->sync())->toBe(PresentSync::IMMEDIATE);

    $routed->release();
    $router->shutdown();
});

it('says how the painter shows its frames in the painting side\'s answers to a prepare on a surface and to a sync', function () {
    test()->app['config']['painting.sync'] = 'immediate';
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();
    $host = new PaintingWorkerHost($bridge);

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    $painter->syncs = [PresentSync::IMMEDIATE];

    $prepared = $host->handle([
        'cmd' => 'prepareOn', 'name' => 'shaded', 'width' => 320, 'height' => 240, 'scale' => 2.0, 'format' => null,
        'rotation' => 'NONE', 'kind' => 'COCOA_VIEW', 'address' => 0x5150, 'display' => 0, 'api' => null,
    ]);
    $refused = $host->handle(['cmd' => 'sync', 'name' => 'shaded', 'sync' => 'latest']);
    $taken = $host->handle(['cmd' => 'sync', 'name' => 'shaded', 'sync' => 'synced']);

    expect([$prepared['ok'], $prepared['sync']])->toBe([true, 'immediate'])
        ->and([$refused['ok'], $refused['sync']])->toBe([false, 'immediate'])
        ->and([$taken['ok'], $taken['sync']])->toBe([true, 'synced']);
});

