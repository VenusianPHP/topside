<?php

use Voyager\Signals\SignalDispatcher;
use Surface\Drawing\ShaderSurface;
use Surface\Drawing\CommandBuffer;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowBridgeRepository;
use Surface\Core\Shells\ActorStageShell;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\AnnouncesLeaving;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\Shading\TargetShape;
use Surface\Contracts\Painting\Shading\LeavesSurfaces;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Routing\HeldPaintingWorker;

/*
 * A window a painter draws on is closed once the painter has let its surface go. No test in this
 * file opens a window on screen or calls a graphics language. Where a painter's answer has to be
 * late, the test holds the worker's promise and lets it go itself: nothing here waits on time.
 */

/**
 * A staged test window whose surface a painter can be prepared on by a native handle.
 *
 * @return array{0: TestWindow, 1: ShaderSurface}
 */
function closingWindow(): array
{
    $app = test()->app;
    $app->registerInstance('event-loop', test()->loop = testLoop());
    $windows = new TestWindowBridge($app);
    $windows->bringOnline();

    /** @var TestWindow $window */
    $window = $windows->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 2.0);
    $window->backing = new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_VIEW, 0x5150));
    $window->queueSurface($surface = new ShaderSurface())->stage();

    return [$window, $surface];
}

/**
 * A routed painter prepared on the surface, over a worker whose answers the test holds.
 *
 * @return array{0: RoutedPainter, 1: HeldPaintingWorker}
 */
function heldPainterOn(ShaderSurface $surface): array
{
    $worker = new HeldPaintingWorker(test()->loop);
    $routed = new RoutedPainter('main', $worker, test()->loop);
    expect($routed->prepareOn($surface))->toBeTrue();

    return [$routed, $worker];
}

/**
 * A shader painter on the loop, with every role shader loaded, not yet prepared.
 */
function loopPainter(): TestShaderPainter
{
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());

    return $painter;
}

it('closes a window with no painter on it in the call, as it always did', function () {
    [$window, $surface] = closingWindow();
    $after = null;

    $window->closeWhenLeft(function () use (&$after, $window): void {
        $after = $window->status();
    });

    expect($surface)->toBeInstanceOf(AnnouncesLeaving::class)
        ->and($window->closed)->toBe(1)
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($after)->toBe(ProvisioningStatus::UNPROVISIONED);
});

it('closes nothing while a painter still holds the surface, and closes the window once the painter has let it go', function () {
    [$window, $surface] = closingWindow();
    [$routed, $worker] = heldPainterOn($surface);

    $closing = $window->closing();

    // The painter was asked to leave, and has not answered: the window is as it was, and the surface draws no more.
    expect($worker->holds('leaving'))->toBe(1)
        ->and($closing->settled())->toBeFalse()
        ->and($window->closed)->toBe(0)
        ->and($window->status())->toBe(ProvisioningStatus::STAGED)
        ->and($surface->drawable())->toBeFalse()
        ->and($routed->surface())->toBeNull();

    $worker->letGo('leaving', true);

    expect(test()->loop->await($closing))->toBeTrue()
        ->and($window->closed)->toBe(1)
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
});

it('asks the painter to leave behind a frame it is still painting, and leaves that frame in flight', function () {
    [$window, $surface] = closingWindow();
    [$routed, $worker] = heldPainterOn($surface);
    $frame = new CommandBuffer();
    $frame->paint(0xFF << 24 | 0x112233);
    $frame->finish();
    $submitted = $routed->submit($frame);
    $worker->calls = [];

    $closing = $window->closing();

    // The worker takes what it is sent in order: the frame was sent before the leave.
    expect($worker->holds('render'))->toBe(1)
        ->and($worker->calls)->toBe(['leaving'])
        ->and($routed->inFlight())->toBeTrue()
        ->and($submitted->settled())->toBeFalse()
        ->and($window->closed)->toBe(0);

    $worker->letGo('leaving', true);
    test()->loop->await($closing);

    expect($window->closed)->toBe(1);
});

it('answers a second close request with the same promise, and closes once', function () {
    [$window, $surface] = closingWindow();
    [, $worker] = heldPainterOn($surface);
    $called = 0;

    $first = $window->closing();
    $second = $window->closing();
    $window->closeWhenLeft(function () use (&$called): void {
        $called++;
    });

    expect($second)->toBe($first)
        ->and($worker->holds('leaving'))->toBe(1);

    $worker->letGo('leaving', true);
    test()->loop->await($first);

    expect($window->closed)->toBe(1)
        ->and($called)->toBe(1);
});

it('does not keep a window open for a painting side that was lost', function () {
    [$window, $surface] = closingWindow();
    [, $worker] = heldPainterOn($surface);

    $closing = $window->closing();

    // A lost painting side answers every promise with its lost value: for a leave, false.
    $worker->letGo('leaving', false);

    expect(test()->loop->await($closing))->toBeTrue()
        ->and($window->closed)->toBe(1);
});

it('does not tell a painter that was released, or one that took its registration back', function () {
    [$window, $surface] = closingWindow();
    [$routed, $worker] = heldPainterOn($surface);
    $told = 0;
    $back = $surface->onLeaving(function () use (&$told): null {
        $told++;

        return null;
    });

    $routed->release();
    $back();
    $window->closeWhenLeft();

    expect($worker->holds('leaving'))->toBe(0)
        ->and($told)->toBe(0)
        ->and($window->closed)->toBe(1);
});

it('draws again on a surface that is attached anew after it was left', function () {
    [$window, $surface] = closingWindow();

    expect($surface->drawable())->toBeTrue()
        ->and($surface->leaving())->toBe([])
        ->and($surface->drawable())->toBeFalse();

    $window->closeWhenLeft();
    $window->stage();

    expect($surface->drawable())->toBeTrue();
});

it('has a painter on the loop leave in the call: its frame target and what its package kept on the handle go, the rest stays', function () {
    [$window, $surface] = closingWindow();
    $painter = loopPainter();
    $painter->target_limits = ['side' => 4096, 'colors' => 4];
    $painter->prepareOn($surface);
    $own = $painter->target(new TargetShape(64, 64));
    $painter->calls = [];

    expect($own)->not->toBeNull();

    $window->close();

    expect($painter)->toBeInstanceOf(LeavesSurfaces::class)
        ->and($window->closed)->toBe(1)
        ->and($painter->surface())->toBeNull()
        ->and($painter->status())->toBe(PaintingStatus::UNPREPARED)
        ->and($painter->hooks('freeFrameTarget'))->toHaveCount(1)
        ->and($painter->hooks('forgetHandle'))->toHaveCount(1)
        ->and($painter->hooks('freeShader'))->toBe([])
        ->and($painter->hooks('freeShapedTarget'))->toBe([]);

    // It can be prepared again, and draws with what it kept.
    $window->stage();

    expect($painter->prepareOn($surface))->toBeTrue()
        ->and($painter->hooks('freeShader'))->toBe([])
        ->and($painter->hooks('freeShapedTarget'))->toBe([])
        ->and($painter->begin())->toBeTrue();

    // The target it made before it left is still its own: a frame draws into it.
    $drew = $painter->into($own, function () use ($painter): void {
        $painter->paint(0xFF << 24 | 0x336699);
    });
    $painter->end();

    expect($drew)->toBeTrue();
});

it('refuses, and logs why, to leave a surface it is not on', function () {
    closingWindow();
    $painter = loopPainter();
    $painter->prepare(new SurfaceGeometry(64, 48));

    expect($painter->leaveSurface())->toBeFalse()
        ->and($painter->status())->toBe(PaintingStatus::READY)
        ->and(implode("\n", array_column(test()->app->make('log')->warnings, 'message')))->toContain('did not leave its surface: it is on no surface');
});

it('reaches the painter where it runs through the inline route, and waits in close() for it', function () {
    [$window, $surface] = closingWindow();
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $router = new PaintingRouter(test()->app, test()->loop, testAutoload());
    $routed = $router->painter('shaded', $bridge, PaintingRoute::INLINE);

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    expect($routed->prepareOn($surface))->toBeTrue();

    $window->close();

    expect($window->closed)->toBe(1)
        ->and($painter->surface())->toBeNull()
        ->and($painter->status())->toBe(PaintingStatus::UNPREPARED)
        ->and($routed->surface())->toBeNull()
        ->and(test()->loop->await($routed->leaving()))->toBeFalse();

    $routed->release();
    $router->shutdown();
});

it('has the staged shell dispatch WindowClosed once the window has closed, not before', function () {
    $app = test()->app;
    WindowingEngine::make($app);
    $app->registerSingleton(WindowBridgeRepository::class, fn () => new WindowBridgeRepository($app));
    $app->registerInstance('window-bridge:test', new TestWindowBridge($app));
    $app->registerInstance('event-loop', test()->loop = testLoop());
    $app->registerInstance('signals', new SignalDispatcher($app));
    $app['config']['window-stages.default'] = 'test';
    $app['config']['main.presentation.starting_resolution'] = ['800', '600'];
    $closed = [];
    $app['signals']->listen(WindowClosed::class, function (WindowClosed $mail) use (&$closed): void {
        $closed[] = $mail->window;
    });

    $shell = new ActorStageShell($app);
    $shell->open();

    /** @var TestWindow $window */
    $window = $app['window-bridge:test']->window('main');

    // Something on the stage's surface that has not let it go yet, whose answer the test holds.
    $held = test()->loop->promise();
    $shell->surface()->onLeaving(fn () => $held);

    $window->closeRequested();

    expect($closed)->toBe([])
        ->and($window->closed)->toBe(0);

    $held->resolve(true);
    test()->loop->await($window->closing());

    expect($closed)->toBe(['main'])
        ->and($window->closed)->toBe(1);
});
