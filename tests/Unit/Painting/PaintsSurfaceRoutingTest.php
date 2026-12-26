<?php

use Surface\Drawing\PixelSurface;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Painting\Routing\ProcessPaintingWorker;
use Surface\Painting\Routing\PaintingRouteSelector;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;
use Venusian\Topside\Tests\Fixtures\Painting\TestSurfacePainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestSurfacePaintingBridge;

/*
 * Each test does what an application does: a window is staged with a shader surface, the application
 * asks for a routed painter and prepares it on that surface, and frames are submitted.
 *
 * No test in this file opens a window on screen. TestWindow and TestWindowBridge call no windowing
 * library: stage() only counts and changes state, and measure() and back() answer from fixed values.
 * The handle's address is a made-up number nothing reads through.
 */

/**
 * A test window, which is never on screen, staged with a shader surface naming an API, and backed by a
 * handle.
 *
 * @return array{TestWindow, ShaderSurface}
 */
function stagedForShaders(int $width = 320, int $height = 240): array
{
    $bridge = new TestWindowBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestWindow $window */
    $window = $bridge->window('main');
    $window->measured = new SurfaceGeometry($width, $height, 2.0);
    $window->backing = new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x5150));
    $window->queueSurface($surface = new ShaderSurface('vulkan'))->stage();

    return [$window, $surface];
}

it('never routes a bridge whose painters may not leave the process to a worker process', function () {
    $stays = new TestSurfacePaintingBridge(test()->app);
    $leaves = new TestPaintingBridge(test()->app);

    expect(PaintingRouteSelector::select($stays))->not->toBe(PaintingRoute::PROCESS)
        ->and(PaintingRouteSelector::select($stays, PaintingRoute::PROCESS))->not->toBe(PaintingRoute::PROCESS)
        ->and(PaintingRouteSelector::select($stays, PaintingRoute::INLINE))->toBe(PaintingRoute::INLINE)
        ->and(PaintingRouteSelector::select($stays, PaintingRoute::THREAD))->toBe(PaintingRoute::THREAD)
        ->and(PaintingRouteSelector::select($leaves, PaintingRoute::PROCESS))->toBe(PaintingRoute::PROCESS);
});

it('prepares a routed painter on a surface with its geometry, handle and API name, and paints frames with no memory', function () {
    [, $surface] = stagedForShaders();
    $bridge = new TestSurfacePaintingBridge(test()->app);
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, testAutoload());
    $routed = $router->painter('main', $bridge, PaintingRoute::INLINE);

    expect($routed->prepareOn($surface))->toBeTrue()
        ->and($routed->surface())->toBe($surface)
        ->and($routed->memory())->toBeNull()
        ->and($routed->geometry())->toEqual(new SurfaceGeometry(320, 240, 2.0));

    /** @var TestSurfacePainter $painter */
    $painter = $bridge->painter('main');

    expect($painter->prepared_on)->toHaveCount(1)
        ->and($painter->prepared_on[0]['geometry'])->toEqual(new SurfaceGeometry(320, 240, 2.0))
        ->and($painter->prepared_on[0]['handle'])->toEqual(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x5150))
        ->and($painter->prepared_on[0]['api'])->toBe('vulkan')
        ->and($painter->surface())->not->toBe($surface);

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24 | 0xFF0000);
    $buffer->finish();

    expect($loop->await($routed->submit($buffer))->ok)->toBeTrue();

    $routed->release();

    expect($routed->surface())->toBeNull()
        ->and($bridge->online())->toBeFalse();

    $router->shutdown();
});

it('prepares the painter on its surface again before a frame when the surface changed', function () {
    [$window, $surface] = stagedForShaders();
    $bridge = new TestSurfacePaintingBridge(test()->app);
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, testAutoload());
    $routed = $router->painter('main', $bridge, PaintingRoute::INLINE);
    $routed->prepareOn($surface);

    /** @var TestSurfacePainter $painter */
    $painter = $bridge->painter('main');
    $first = new CommandBuffer();
    $first->paint(0xFF << 24 | 0xFF0000);
    $first->finish();
    $loop->await($routed->submit($first));

    expect($painter->prepared_on)->toHaveCount(1);

    $window->measured = new SurfaceGeometry(640, 480, 2.0);
    $window->refresh();
    $second = new CommandBuffer();
    $second->paint(0xFF << 24 | 0x00FF00);
    $second->finish();

    expect($loop->await($routed->submit($second))->ok)->toBeTrue()
        ->and($painter->prepared_on)->toHaveCount(2)
        ->and($painter->prepared_on[1]['geometry'])->toEqual(new SurfaceGeometry(640, 480, 2.0))
        ->and($painter->prepared_on[1]['generation'])->toBeGreaterThan($painter->prepared_on[0]['generation'])
        ->and($routed->geometry())->toEqual(new SurfaceGeometry(640, 480, 2.0));

    $router->shutdown();
});

it('refuses a surface that is not attached, one with no handle, and a painter that paints no surface', function () {
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, testAutoload());
    $routed = $router->painter('main', new TestSurfacePaintingBridge(test()->app), PaintingRoute::INLINE);

    expect($routed->prepareOn(new ShaderSurface()))->toBeFalse();

    $bridge = new TestWindowBridge(test()->app);
    $bridge->bringOnline();
    /** @var TestWindow $window */
    $window = $bridge->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 1.0);
    $window->backing = new SurfaceBacking();
    $window->queueSurface($bare = new PixelSurface())->stage();

    expect($routed->prepareOn($bare))->toBeFalse()
        ->and($routed->surface())->toBeNull();

    $router->shutdown();
    (new TestWindowBridge(test()->app))->reset();

    [, $surface] = stagedForShaders();
    $plain = $router->painter('plain', new TestPaintingBridge(test()->app), PaintingRoute::INLINE);

    expect($plain->prepareOn($surface))->toBeFalse();

    $router->shutdown();
});

it('refuses, and logs why, to prepare a painter in a worker process on a surface', function () {
    [, $surface] = stagedForShaders();
    $worker = new ProcessPaintingWorker(TestSurfacePaintingBridge::class, testAutoload(), test()->app, testLoop());

    expect($worker->prepareOn('main', $surface->geometry(), $surface->backing()->handle, 'vulkan'))->toBeFalse()
        ->and(test()->app->make('log')->logged("it runs in a worker process, where the surface's native handle means nothing"))->toBeTrue();
});
