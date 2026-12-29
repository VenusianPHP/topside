<?php

use Surface\Drawing\CommandBuffer;
use Surface\Drawing\ShaderSurface;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\ReadiesSurfaces;
use Surface\Contracts\Painting\PaintingFrameResult;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Painting\TestSurfacePainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestSurfacePaintingBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Routing\HeldPaintingWorker;

/*
 * Showing a frame on a surface: a whole frame a package finishes straight onto the surface, and what
 * a library readies on the window's side before a painter is prepared on it.
 *
 * No test in this file opens a window on screen. The test window bridge calls no windowing library,
 * the handles are made-up numbers nothing reads through, and the painters call no graphics language:
 * each keeps what its hooks were handed.
 */

/**
 * A surface of a test window, which is never on screen, backed by a view's handle. It names no API:
 * whoever draws makes its own graphics surface from the handle.
 */
function presentSurface(): ShaderSurface
{
    $windows = new TestWindowBridge(test()->app);
    $windows->bringOnline();

    /** @var TestWindow $window */
    $window = $windows->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 2.0);
    $window->backing = new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_VIEW, 0x5150));
    $window->queueSurface($surface = new ShaderSurface())->stage();

    return $surface;
}

/**
 * A shader painter holding a shader for every role and one named 'glow', prepared on a surface, or
 * in memory when given none.
 */
function presentPainter(?ShaderSurface $surface, bool $finishes): TestShaderPainter
{
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    is_null($surface) ? $painter->prepare(new SurfaceGeometry(100, 80)) : $painter->prepareOn($surface);
    $painter->finishes_on_surface = $finishes;
    $painter->calls = [];

    return $painter;
}

function presentFrame(): CommandBuffer
{
    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24 | 0x336699);
    $buffer->fillRect(4.0, 4.0, 8.0, 8.0, 0xFF << 24 | 0xFF0000);
    $buffer->finish();

    return $buffer;
}

/**
 * The names of the hooks that end a frame, in the order they were called.
 *
 * @return list<string>
 */
function frameEnding(TestShaderPainter $painter): array
{
    return array_values(array_filter(
        array_column($painter->calls, 'hook'),
        fn (string $hook) => in_array($hook, ['endPass', 'finishOnSurface', 'show', 'readInto'], true),
    ));
}

/**
 * What a library does on the window's side, kept in order with what the worker had been asked by then.
 */
function readying(HeldPaintingWorker $worker): ReadiesSurfaces
{
    return new class($worker) implements ReadiesSurfaces {
        /** @var list<string> */
        public array $journal = [];

        public function __construct(private readonly HeldPaintingWorker $worker) {}

        public function readySurface(NativeHandle $handle, SurfaceGeometry $geometry): NativeHandle
        {
            $this->journal[] = sprintf('ready %s 0x%x %dx%d after [%s]', $handle->kind->name, $handle->address, $geometry->width, $geometry->height, implode(',', $this->worker->calls));

            // What the painter is handed: a layer this side made for the view.
            return new NativeHandle(NativeHandleKind::COCOA_LAYER, $handle->address + 1);
        }

        public function leaveSurface(NativeHandle $readied): void
        {
            $this->journal[] = sprintf('leave %s 0x%x after [%s]', $readied->kind->name, $readied->address, implode(',', $this->worker->calls));
        }
    };
}

it('hands a whole frame on a surface to the package to finish there, and neither closes the pass nor shows it', function () {
    $painter = presentPainter(presentSurface(), finishes: true);

    expect($painter->render(presentFrame()))->toBeTrue();

    $finish = $painter->hooks('finishOnSurface');

    expect(frameEnding($painter))->toBe(['finishOnSurface'])
        ->and($finish[0]['target']->target)->toBe('frame')
        // As the frame's pass was opened the package could tell it may be the one it finishes.
        ->and(array_column($painter->hooks('beginPass'), 'ends_on_surface'))->toBe([true]);
});

it('ends a frame of changed rectangles as it always did, asking the package nothing', function () {
    $painter = presentPainter(presentSurface(), finishes: true);
    $painter->render(presentFrame());
    $painter->calls = [];

    expect($painter->render(presentFrame(), new Rect(0.0, 0.0, 16.0, 16.0)))->toBeTrue()
        ->and(frameEnding($painter))->toBe(['endPass', 'show'])
        ->and(array_column($painter->hooks('beginPass'), 'ends_on_surface'))->toBe([false]);
});

it('closes the pass and shows the frame when the package declines to finish it', function () {
    $painter = presentPainter(presentSurface(), finishes: false);

    expect($painter->render(presentFrame()))->toBeTrue()
        ->and(frameEnding($painter))->toBe(['finishOnSurface', 'endPass', 'show']);
});

it('never asks a painter that paints into memory to finish on a surface', function () {
    $painter = presentPainter(null, finishes: true);

    expect($painter->render(presentFrame()))->toBeTrue()
        ->and(frameEnding($painter))->toBe(['endPass', 'readInto'])
        ->and(array_column($painter->hooks('beginPass'), 'ends_on_surface'))->toBe([false]);
});

it('shows a whole frame the old way when its last pass was not on the frame\'s target', function () {
    $painter = presentPainter(presentSurface(), finishes: true);
    $offscreen = $painter->offscreen(50, 40);
    $painter->calls = [];

    $painter->begin();
    $painter->into($offscreen, fn () => $painter->draw('glow', null, 4));
    $painter->end();

    // The frame's pass, then the offscreen's, which is not one a frame is finished from.
    expect(array_column($painter->hooks('beginPass'), 'ends_on_surface'))->toBe([true, false])
        ->and($painter->hooks('finishOnSurface'))->toBe([])
        ->and(array_slice(frameEnding($painter), -1))->toBe(['show']);
});

it('answers the handle it was handed, and leaves nothing, for a library with nothing to ready', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $handle = new NativeHandle(NativeHandleKind::COCOA_VIEW, 0x5150);

    expect($bridge)->toBeInstanceOf(ReadiesSurfaces::class)
        ->and($bridge->readySurface($handle, new SurfaceGeometry(320, 240)))->toBe($handle);

    $bridge->leaveSurface($handle);
});

it('readies the surface on the caller\'s side before the prepare is sent, and hands the painter what was readied', function () {
    $surface = presentSurface();
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $side = readying($worker);
    $routed = new RoutedPainter('main', $worker, $loop, $side);

    $preparing = $routed->preparingOn($surface);

    expect($side->journal)->toBe(['ready COCOA_VIEW 0x5150 320x240 after [attaching]'])
        ->and($worker->calls)->toBe(['attaching', 'preparingOn'])
        ->and($worker->handles)->toEqual([new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x5151)])
        ->and($preparing->settled())->toBeFalse();

    $worker->letGo('preparingOn', true);

    expect($loop->await($preparing))->toBeTrue()
        ->and($side->journal)->toHaveCount(1);
});

it('takes out what it readied once the release is answered, and not before', function () {
    $surface = presentSurface();
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $side = readying($worker);
    $routed = new RoutedPainter('main', $worker, $loop, $side);
    $prepared = $routed->preparingOn($surface);
    $worker->letGo('preparingOn', true);
    $loop->await($prepared);

    $releasing = $routed->releasing();

    expect($side->journal)->toHaveCount(1)
        ->and($releasing->settled())->toBeFalse();

    $worker->letGo('releasing', true);

    expect($loop->await($releasing))->toBeTrue()
        ->and($side->journal[1])->toBe('leave COCOA_LAYER 0x5151 after [attaching,preparingOn,releasing]');
});

it('takes out what it readied for a prepare the painter refused', function () {
    $surface = presentSurface();
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $side = readying($worker);
    $routed = new RoutedPainter('main', $worker, $loop, $side);

    $preparing = $routed->preparingOn($surface);
    $worker->letGo('preparingOn', false);

    expect($loop->await($preparing))->toBeFalse()
        ->and($side->journal[1])->toBe('leave COCOA_LAYER 0x5151 after [attaching,preparingOn]')
        ->and($routed->surface())->toBeNull();
});

it('keeps what it readied when the painter is prepared on the same surface again, and takes it out when it leaves for memory', function () {
    $surface = presentSurface();
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $side = readying($worker);
    $routed = new RoutedPainter('main', $worker, $loop, $side);

    foreach ([1, 2] as $time) {
        $prepared = $routed->preparingOn($surface);
        $worker->letGo('preparingOn', true);
        $loop->await($prepared);
    }

    // Readied twice, the same both times, and nothing taken out between.
    expect($side->journal)->toHaveCount(2)
        ->and($side->journal[1])->toStartWith('ready COCOA_VIEW 0x5150');

    $prepared = $routed->preparing(new SurfaceGeometry(64, 64));
    $worker->letGo('preparing', new Surface\Contracts\Drawing\PixelMemory(0x2000, 256));

    expect($loop->await($prepared))->toBeTrue()
        ->and($side->journal[2])->toBe('leave COCOA_LAYER 0x5151 after [attaching,preparingOn,preparingOn,preparing]');
});

it('readies through the bridge the router was given, on the inline route too', function () {
    $surface = presentSurface();
    $bridge = new class(test()->app) extends TestSurfacePaintingBridge {
        /** @var list<string> */
        public array $journal = [];

        public function readySurface(NativeHandle $handle, SurfaceGeometry $geometry): NativeHandle
        {
            $this->journal[] = "ready {$handle->kind->name}";

            return new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x7777);
        }

        public function leaveSurface(NativeHandle $readied): void
        {
            $this->journal[] = sprintf('leave 0x%x', $readied->address);
        }
    };
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, testAutoload());
    $routed = $router->painter('main', $bridge, PaintingRoute::INLINE);

    expect($routed->prepareOn($surface))->toBeTrue();

    /** @var TestSurfacePainter $painter */
    $painter = $bridge->painter('main');

    expect($bridge->journal)->toBe(['ready COCOA_VIEW'])
        ->and($painter->prepared_on[0]['handle'])->toEqual(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x7777));

    $routed->release();

    expect($bridge->journal)->toBe(['ready COCOA_VIEW', 'leave 0x7777']);

    $router->shutdown();
});
