<?php

use Surface\Drawing\CommandBuffer;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;
use Venusian\Topside\Tests\Fixtures\RecordingLog;
use Venusian\Topside\Tests\Fixtures\Painting\TestPainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestCanvas;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/*
 * No test in this file opens a window on screen. TestWindow and TestWindowBridge call no windowing
 * library: stage() only counts and changes state, measure() and back() answer from fixed values, and
 * output() keeps the pixels it is handed. TestCanvas and FakeHybridWindow call no toolkit either.
 */

/**
 * A test window staged with a pixel surface, its fixed geometry stating $format.
 *
 * @return array{TestWindow, PixelSurface}
 */
function stagedForPresenting(?PixelFormat $format = PixelFormat::XRGB8888): array
{
    $bridge = new TestWindowBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestWindow $window */
    $window = $bridge->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 2.0, $format);
    $window->queueSurface($surface = new PixelSurface())->stage();

    return [$window, $surface];
}

/**
 * A painter of the test library, prepared for $geometry in $format.
 */
function painterFor(SurfaceGeometry $geometry, PixelFormat $format = PixelFormat::ARGB8888): TestPainter
{
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestPainter $painter */
    $painter = $bridge->painter('presenting');
    $painter->allowed_formats = [PixelFormat::ARGB8888, PixelFormat::RGB565, PixelFormat::XRGB8888];
    $painter->prepare($geometry, $format);

    return $painter;
}

function presentingLog(): RecordingLog
{
    return test()->app->make('log');
}

it('hands a painter\'s memory and the rectangles it repainted to the window that hosts the surface', function () {
    [$window, $surface] = stagedForPresenting();
    $painter = painterFor($surface->geometry());

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF336699);
    $buffer->finish();
    $painter->render($buffer, new Rect(10.0, 20.0, 30.0, 40.0));

    expect($surface->present($painter))->toBeTrue()
        ->and($window->shown)->toHaveCount(1)
        ->and($window->shown[0][0])->toEqual($painter->memory())
        ->and($window->shown[0][1])->toEqual($painter->repainted())
        ->and($painter->repainted())->not->toBe([]);
});

it('hands the same to the canvas that hosts the surface', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $kit = (new TestToolkitBridge(test()->app))->kit(new FakeHybridWindow('main', $windowBridge));

    /** @var TestCanvas $canvas */
    $canvas = $kit->column('root')->canvas('stage', $surface = new PixelSurface());
    $canvas->format = PixelFormat::ARGB8888;
    $canvas->layOut(400, 300);
    $kit->settle();

    $painter = painterFor($surface->geometry());

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF000000);
    $buffer->finish();
    $painter->render($buffer);

    expect($surface->present($painter))->toBeTrue()
        ->and($canvas->shown)->toHaveCount(1)
        ->and($canvas->shown[0][0])->toEqual($painter->memory())
        ->and($canvas->shown[0][1])->toEqual($painter->repainted());
});

it('shows a painter of ARGB8888 on a host of XRGB8888, whose unused byte the host ignores', function () {
    [$window, $surface] = stagedForPresenting(PixelFormat::XRGB8888);

    expect($surface->present(painterFor($surface->geometry(), PixelFormat::ARGB8888)))->toBeTrue()
        ->and($window->shown)->toHaveCount(1);
});

it('refuses, and logs why, each surface and painter it cannot show', function (Closure $case, string $why) {
    [$surface, $painter, $host] = $case();

    expect($surface->present($painter))->toBeFalse()
        ->and($host?->shown ?? [])->toBe([])
        ->and(presentingLog()->logged($why))->toBeTrue();
})->with([
    'a surface that is not attached' => [function () {
        [$window, $surface] = stagedForPresenting();
        $painter = painterFor($surface->geometry());
        $window->close();

        return [$surface, $painter, $window];
    }, 'it is not attached'],
    'a shader surface' => [function () {
        $bridge = new TestWindowBridge(test()->app);
        $bridge->bringOnline();
        $window = $bridge->window('main');
        $window->measured = new SurfaceGeometry(320, 240, 2.0, PixelFormat::XRGB8888);
        $window->queueSurface($surface = new ShaderSurface())->stage();

        return [$surface, painterFor($surface->geometry()), $window];
    }, 'not as pixels'],
    'a host that states no format' => [function () {
        [$window, $surface] = stagedForPresenting(null);

        return [$surface, painterFor($surface->geometry()), $window];
    }, 'states no pixel format'],
    'a painter that was never prepared' => [function () {
        [$window, $surface] = stagedForPresenting();
        $bridge = new TestPaintingBridge(test()->app);
        $bridge->bringOnline();

        return [$surface, $bridge->painter('unprepared'), $window];
    }, 'holds no pixels'],
    'a painter prepared for another size' => [function () {
        [$window, $surface] = stagedForPresenting();

        return [$surface, painterFor(new SurfaceGeometry(320, 200, 2.0)), $window];
    }, 'prepared for 320 x 200 pixels and the surface is 320 x 240'],
    'a painter of another format' => [function () {
        [$window, $surface] = stagedForPresenting(PixelFormat::XRGB8888);

        return [$surface, painterFor($surface->geometry(), PixelFormat::RGB565), $window];
    }, 'paints RGB565 and its host shows XRGB8888'],
    'a library that showed nothing' => [function () {
        [$window, $surface] = stagedForPresenting();
        $window->outputs = false;

        return [$surface, painterFor($surface->geometry()), null];
    }, 'its library showed nothing'],
]);

it('refuses pixels for a surface its host does not hold', function () {
    [$window] = stagedForPresenting();
    $stranger = new PixelSurface();

    expect($window->showPixels($stranger, new PixelMemory(0x4000, 1280)))->toBeFalse()
        ->and($window->shown)->toBe([])
        ->and(presentingLog()->logged('the surface is not the one it hosts'))->toBeTrue();
});

it('presents a routed painter from onPainted(), which runs before the frame\'s promise settles', function () {
    [$window, $surface] = stagedForPresenting();
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, dirname(__DIR__, 3).'/vendor/autoload.php');
    $routed = $router->painter('routed', new TestPaintingBridge(test()->app), PaintingRoute::INLINE);
    $routed->prepare($surface->geometry());

    $order = [];
    $routed->onPainted(function (PaintingFrameResult $frame) use (&$order, $surface, $routed): void {
        $order[] = 'painted';
        $order[] = $frame->ok && $surface->present($routed) ? 'shown' : 'not shown';
    });

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF112233);
    $buffer->finish();

    $result = $loop->await($routed->submit($buffer)->then(function (PaintingFrameResult $frame) use (&$order) {
        $order[] = 'settled';

        return $frame;
    }));

    expect($result->ok)->toBeTrue()
        ->and($order)->toBe(['painted', 'shown', 'settled'])
        ->and($routed->geometry()->format)->toBe(PixelFormat::ARGB8888)
        ->and($window->shown)->toHaveCount(1)
        ->and($window->shown[0][0])->toEqual($routed->memory())
        ->and($window->shown[0][1])->toEqual($result->repainted);

    $routed->release();
    $router->shutdown();
});
