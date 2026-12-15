<?php

use Surface\Drawing\PixelSurface;
use Surface\Drawing\CommandBuffer;
use Surface\Displays\MappedDisplay;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use GeneralPurposeIO\Contracts\Memory\LendsMemory;
use GeneralPurposeIO\Contracts\Memory\MemoryRegion;
use Venusian\Topside\Tests\Fixtures\Displays\TestScanout;
use Venusian\Topside\Tests\Fixtures\Displays\TestMemoryDriver;
use Venusian\Topside\Tests\Fixtures\Painting\TestPainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

/*
 * No test in this file draws on a screen: TestScanout is memory of a display's size.
 */

beforeEach(function () {
    if (!function_exists('posi_mem_alloc')) {
        $this->markTestSkipped('reads and writes memory with ext-posi');
    }
});

/**
 * @return array{MappedDisplay, PixelSurface, TestScanout, TestMemoryDriver}
 */
function openDisplay(int $fourcc = 0x34325258, int $bytes = 4, int $padding = 8): array
{
    $driver = new TestMemoryDriver($scanout = new TestScanout(8, 6, 8 * $bytes + $padding, $fourcc));
    $display = new MappedDisplay(test()->app, $driver, 'DSI-2', 2.0);
    $display->queueSurface($surface = new PixelSurface());

    expect($display->open())->toBeTrue();

    return [$display, $surface, $scanout, $driver];
}

/**
 * A prepared painter whose memory is real, each of its rows filled with its own digit.
 */
function paintedRows(PixelSurface $surface, ?PixelMemory $into = null): TestPainter
{
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    $into ??= new PixelMemory(posi_mem_alloc(8 * 4 * 6), 8 * 4);

    for ($y = 0; $y < 6; $y++) {
        posi_mem_write($into->address, str_repeat((string) $y, 32), $y * $into->pitch);
    }

    /** @var TestPainter $painter */
    $painter = $bridge->painter('display');
    $painter->prepare($surface->geometry(), PixelFormat::ARGB8888, $into);

    return $painter;
}

function paintOn(TestPainter $painter, Rect ...$changed): void
{
    $buffer = new CommandBuffer();
    $buffer->paint(0xFF336699);
    $buffer->finish();
    $painter->render($buffer, ...$changed);
}

it('attaches its surface with the display\'s size, format and memory', function () {
    [$display, $surface, $scanout] = openDisplay();

    expect($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->host())->toBe($display)
        ->and([$surface->geometry()->width, $surface->geometry()->height, $surface->geometry()->scale])->toBe([8, 6, 2.0])
        ->and($surface->geometry()->format)->toBe(PixelFormat::XRGB8888)
        ->and($surface->backing()->memory)->toEqual(new PixelMemory($scanout->region()->address, 40))
        ->and($surface->backing()->handle)->toBeNull();
});

it('copies a frame into the display row by row, then only what the next frame changed', function () {
    [, $surface, $scanout] = openDisplay();
    $painter = paintedRows($surface);
    paintOn($painter);

    expect($surface->present($painter))->toBeTrue()
        ->and($scanout->row(0, 0, 8, 4))->toBe(str_repeat('0', 32))
        ->and($scanout->row(5, 0, 8, 4))->toBe(str_repeat('5', 32))
        // The bytes between one row's end and the next row's start are the display's own.
        ->and($scanout->row(0, 8, 2, 4))->toBe(str_repeat("\0", 8));

    for ($y = 0; $y < 6; $y++) {
        posi_mem_write($painter->memory()->address, str_repeat('x', 32), $y * 32);
    }

    // In points, at two pixels a point: pixels 2 to 6 across, 2 to 4 down.
    paintOn($painter, new Rect(1.0, 1.0, 2.0, 1.0));

    expect($surface->present($painter))->toBeTrue()
        ->and($scanout->row(1, 0, 8, 4))->toBe(str_repeat('1', 32))
        ->and($scanout->row(2, 0, 8, 4))->toBe(str_repeat('2', 8).str_repeat('x', 16).str_repeat('2', 8))
        ->and($scanout->row(4, 0, 8, 4))->toBe(str_repeat('4', 32))
        ->and($scanout->presented[1])->toBe([[2, 2, 4, 2]]);
});

it('copies nothing when the painter paints in the display\'s own memory', function () {
    [, $surface, $scanout] = openDisplay();
    $painter = paintedRows($surface, $surface->backing()->memory);
    paintOn($painter);

    expect($surface->present($painter))->toBeTrue()
        ->and($painter->memory()->address)->toBe($scanout->region()->address)
        ->and($scanout->row(3, 0, 8, 4))->toBe(str_repeat('3', 32))
        ->and($scanout->presented)->toHaveCount(1);
});

it('cuts what changed to the display, and shows nothing for what lies outside it', function () {
    [$display, $surface, $scanout] = openDisplay();
    $painter = paintedRows($surface);

    expect($display->showPixels($surface, $painter->memory(), new Rect(6.5, 4.5, 10.0, 10.0)))->toBeTrue()
        ->and($display->showPixels($surface, $painter->memory(), new Rect(20.0, 0.0, 4.0, 4.0)))->toBeTrue()
        ->and($scanout->presented)->toBe([[[6, 4, 2, 2]]])
        ->and($scanout->row(5, 0, 8, 4))->toBe(str_repeat("\0", 24).str_repeat('5', 8));
});

it('gives the display back on close, and opens it again for the same surface', function () {
    $driver = new TestMemoryDriver($scanout = new TestScanout(8, 6, 16, 0x36314752));
    $display = new MappedDisplay(test()->app, $driver, 0);
    $display->queueSurface($surface = new PixelSurface())->open();
    $generation = $surface->generation();

    $display->close();

    expect($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->generation())->toBeGreaterThan($generation)
        ->and($display->drawingSurface())->toBe($surface)
        ->and($display->opened())->toBeFalse()
        ->and(fn () => $scanout->region())->toThrow(GeneralPurposeIO\Contracts\Memory\MemoryException::class)
        ->and($driver->connections->has(0))->toBeFalse();

    $display->unqueueSurface();
    expect($surface->host())->toBeNull();
});

it('logs why it did not open, and leaves nothing open behind it', function (Closure $driver, string|int $device, string $why) {
    $driver = $driver();
    $display = new MappedDisplay(test()->app, $driver, $device);
    $display->queueSurface($surface = new PixelSurface());

    expect($display->open())->toBeFalse()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($driver->connections->has($device))->toBeFalse()
        ->and(test()->app->make('log')->logged($why))->toBeTrue();
})->with([
    'a display that is not there' => [fn () => new TestMemoryDriver(new TestScanout(8, 6, 32, 0x34325258)), 'missing', 'no card has a connector of that name'],
    'a format no surface has' => [fn () => new TestMemoryDriver(new TestScanout(8, 6, 32, 0x3231564E)), 'DSI-2', 'its pixel format, 0x3231564E'],
    'memory no display shows' => [fn () => new TestMemoryDriver(new class implements LendsMemory {
        public function region(): MemoryRegion
        {
            return new MemoryRegion(0x1000, 64);
        }

        public function release(): void {}
    }), 'frames', 'is not on a display'],
]);

it('says a frame was not shown when the display refuses it', function () {
    [, $surface, $scanout] = openDisplay();
    $painter = paintedRows($surface);
    paintOn($painter);
    $scanout->refuses = true;

    expect($surface->present($painter))->toBeFalse()
        ->and(test()->app->make('log')->logged('it was unplugged'))->toBeTrue();
});
