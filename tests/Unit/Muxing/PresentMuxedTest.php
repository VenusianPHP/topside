<?php

use Surface\Muxing\Muxing;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\CommandBuffer;
use Surface\Muxing\PixelMuxerManager;
use Surface\Muxing\MuxingServiceProvider;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Muxing\PixelConversion;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Painting\Routing\PaintingRouter;
use Venusian\Topside\Tests\Fixtures\Painting\TestPainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Muxing\TestPixelConverter;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/*
 * Each test does what an application does: drivers are registered and named in config, a surface is
 * staged, a painter paints and is presented.
 *
 * No test in this file opens a window on screen. TestWindow and TestWindowBridge call no windowing
 * library: stage() only counts and changes state, measure() and back() answer from fixed values, and
 * output() keeps the pixels it is handed.
 */

/**
 * Adds each driver as a package does, and names them in config in that order.
 *
 * @param array<string, TestPixelConverter> $drivers
 */
function muxers(array $drivers): void
{
    $app = test()->app;
    (new MuxingServiceProvider($app))->register();
    $app['config']['muxing.drivers'] = array_keys($drivers);

    foreach ($drivers as $name => $driver) {
        $app->get(PixelMuxerManager::class)->extend($name, fn () => $driver);
    }
}

/**
 * A test window, which is never on screen, staged with a pixel surface, its fixed geometry stating $format.
 *
 * @return array{TestWindow, PixelSurface}
 */
function stagedShowing(PixelFormat $format, ?PixelMemory $lent = null): array
{
    $bridge = new TestWindowBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestWindow $window */
    $window = $bridge->window('main');
    $window->measured = new SurfaceGeometry(320, 240, 1.0, $format);
    $window->backing = new SurfaceBacking(memory: $lent);
    $window->queueSurface($surface = new PixelSurface())->stage();

    return [$window, $surface];
}

function muxedPainter(SurfaceGeometry $geometry, PixelFormat $format = PixelFormat::ARGB8888, ?PixelMemory $into = null): TestPainter
{
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestPainter $painter */
    $painter = $bridge->painter('muxed');
    $painter->allowed_formats = [PixelFormat::ARGB8888, PixelFormat::RGB565];
    $painter->prepare($geometry, $format, $into);

    return $painter;
}

function paintFrame(TestPainter $painter, Rect ...$changed): void
{
    $buffer = new CommandBuffer();
    $buffer->paint(0xFF336699);
    $buffer->finish();
    $painter->render($buffer, ...$changed);
}

it('shows a frame through one driver, then only the rectangle the next frame changed', function () {
    muxers(['one' => $driver = new TestPixelConverter(new PixelConversion(PixelFormat::ARGB8888, PixelFormat::RGB565))]);
    [$window, $surface] = stagedShowing(PixelFormat::RGB565);
    $painter = muxedPainter($surface->geometry());

    paintFrame($painter);
    expect($surface->present($painter))->toBeTrue();

    paintFrame($painter, new Rect(10.0, 20.0, 30.0, 40.0));
    expect($surface->present($painter))->toBeTrue()
        ->and($window->shown)->toHaveCount(2)
        ->and($driver->converted[0]['source'])->toEqual($painter->memory())
        ->and($window->shown[0][0])->toEqual($driver->converted[0]['target'])
        ->and($window->shown[0][1])->toEqual([new Rect(0.0, 0.0, 320.0, 240.0)])
        ->and($window->shown[1][0])->toEqual($window->shown[0][0])
        ->and($window->shown[1][1])->toEqual([new Rect(10.0, 20.0, 30.0, 40.0)])
        ->and($driver->converted[1]['area'])->toEqual(new Rect(10.0, 20.0, 30.0, 40.0));
});

it('shows a frame through two drivers, the second in the memory the first wrote', function () {
    muxers([
        'first' => $first = new TestPixelConverter(new PixelConversion(PixelFormat::ARGB8888, PixelFormat::RGB565)),
        'second' => $second = new TestPixelConverter(new PixelConversion(PixelFormat::RGB565, PixelFormat::RGB565_BE, true)),
    ]);
    [$window, $surface] = stagedShowing(PixelFormat::RGB565_BE, new PixelMemory(0x2000, 640));
    $painter = muxedPainter($surface->geometry());
    paintFrame($painter);

    expect($surface->present($painter))->toBeTrue()
        ->and($second->converted[0]['source'])->toEqual($first->converted[0]['target'])
        ->and($second->converted[0]['target'])->toEqual($first->converted[0]['target'])
        ->and($window->shown[0][0])->toEqual($first->converted[0]['target'])
        ->and($window->shown[0][0]->address)->not->toBe(0x2000);
});

it('writes straight into memory the host lends', function () {
    muxers(['one' => new TestPixelConverter(new PixelConversion(PixelFormat::ARGB8888, PixelFormat::RGB565))]);
    [$window, $surface] = stagedShowing(PixelFormat::RGB565, $lent = new PixelMemory(0x2000, 640));
    $painter = muxedPainter($surface->geometry());
    paintFrame($painter);

    expect($surface->present($painter))->toBeTrue()
        ->and($window->shown[0][0])->toEqual($lent);
});

it('widens a changed rectangle to the rows that share a byte', function () {
    muxers(['pages' => new TestPixelConverter(new PixelConversion(PixelFormat::ARGB8888, PixelFormat::R1_PAGES))]);
    [$window, $surface] = stagedShowing(PixelFormat::R1_PAGES);
    $painter = muxedPainter($surface->geometry());
    paintFrame($painter);
    $surface->present($painter);

    paintFrame($painter, new Rect(10.0, 20.0, 30.0, 40.0));

    expect($surface->present($painter))->toBeTrue()
        ->and($window->shown[1][1])->toEqual([new Rect(10.0, 16.0, 30.0, 48.0)]);
});

it('shows the whole frame again after the surface is resized', function () {
    muxers(['one' => new TestPixelConverter(new PixelConversion(PixelFormat::ARGB8888, PixelFormat::RGB565))]);
    [$window, $surface] = stagedShowing(PixelFormat::RGB565);
    $painter = muxedPainter($surface->geometry());
    paintFrame($painter);
    $surface->present($painter);

    $window->measured = new SurfaceGeometry(400, 300, 1.0, PixelFormat::RGB565);
    $window->refresh();
    $painter->prepare($surface->geometry());
    paintFrame($painter);

    expect($surface->present($painter))->toBeTrue()
        ->and($window->shown[1][1])->toEqual([new Rect(0.0, 0.0, 400.0, 300.0)]);
});

it('leaves the painter\'s own frame as it was when its format is converted in place', function () {
    $width = 320;
    $height = 240;
    $address = posi_mem_alloc($width * $height * 2);
    posi_mem_write($address, str_repeat("\x12\x34", $width * $height));

    $driver = new TestPixelConverter(new PixelConversion(PixelFormat::RGB565, PixelFormat::RGB565_BE, true));
    $driver->writes = fn (PixelMemory $target, Rect $area) => posi_mem_write($target->address, "\x34\x12", (int) $area->y * $target->pitch);
    muxers(['swap' => $driver]);

    [$window, $surface] = stagedShowing(PixelFormat::RGB565_BE);
    $painter = muxedPainter($surface->geometry(), PixelFormat::RGB565, new PixelMemory($address, $width * 2));
    paintFrame($painter);

    expect($surface->present($painter))->toBeTrue()
        ->and(posi_mem_read($address, 4))->toBe("\x12\x34\x12\x34")
        ->and(posi_mem_read($window->shown[0][0]->address, 4))->toBe("\x34\x12\x12\x34");

    posi_mem_free($address);
});

it('takes the driver config names first, unless config names one for the formats', function (array $routes, string $used) {
    $drivers = [
        'first' => new TestPixelConverter(new PixelConversion(PixelFormat::ARGB8888, PixelFormat::RGB565)),
        'second' => new TestPixelConverter(new PixelConversion(PixelFormat::ARGB8888, PixelFormat::RGB565)),
    ];
    muxers($drivers);
    test()->app['config']['muxing.routes'] = $routes;
    [, $surface] = stagedShowing(PixelFormat::RGB565);
    $painter = muxedPainter($surface->geometry());
    paintFrame($painter);

    expect($surface->present($painter))->toBeTrue()
        ->and(array_keys(array_filter($drivers, fn (TestPixelConverter $driver) => $driver->converted !== [])))->toBe([$used]);

    Muxing::close();
    expect($drivers['first']->released)->toBeTrue();
})->with([
    'config order' => [[], 'first'],
    'a route of its own' => [['ARGB8888:RGB565' => 'second'], 'second'],
]);

it('refuses to prepare a painter whose format nothing converts, and logs both formats', function () {
    muxers([]);
    [, $surface] = stagedShowing(PixelFormat::RGB565);
    $router = new PaintingRouter(test()->app, testLoop(), dirname(__DIR__, 3).'/vendor/autoload.php');
    $painter = $router->painter('routed', new TestPaintingBridge(test()->app), PaintingRoute::INLINE);

    expect($painter->prepare($surface->geometry()))->toBeFalse()
        ->and(test()->app->make('log')->logged('Pixels in ARGB8888 cannot be shown as RGB565'))->toBeTrue();

    $router->shutdown();
});
