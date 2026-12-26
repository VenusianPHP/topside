<?php

use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\Rotation;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Painting\Testing\MemoryImage;
use Venusian\Topside\Tests\Fixtures\Painting\TestPainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

it('tracks status transitions and logs refusals without corrupting state', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $painter = $bridge->painter('main');
    $log = test()->app->make('log');

    expect($painter->status())->toBe(PaintingStatus::UNPREPARED)
        ->and($painter->memory())->toBeNull()
        ->and($painter->geometry())->toBeNull();

    // Refuses prepare while bridge is offline
    expect($painter->prepare(new SurfaceGeometry(100, 80)))->toBeFalse()
        ->and($painter->status())->toBe(PaintingStatus::UNPREPARED)
        ->and($log->logged('not online'))->toBeTrue();

    // Refuses begin, end, and drawing calls while unprepared
    expect($painter->begin())->toBeFalse()
        ->and($painter->end())->toBeFalse();
    $painter->paint(0xFF << 24 | 0xFF0000);
    expect($painter->calls)->toBeEmpty();

    $bridge->bringOnline();

    // Refuses non-positive dimensions and unsupported format
    expect($painter->prepare(new SurfaceGeometry(0, 80)))->toBeFalse()
        ->and($painter->prepare(new SurfaceGeometry(100, -1)))->toBeFalse()
        ->and($painter->prepare(new SurfaceGeometry(100, 80), PixelFormat::RGB565))->toBeFalse()
        ->and($painter->status())->toBe(PaintingStatus::UNPREPARED);

    // Refuses when library fails allocation
    $painter->fail_allocate = true;
    expect($painter->prepare(new SurfaceGeometry(100, 80)))->toBeFalse()
        ->and($painter->status())->toBe(PaintingStatus::UNPREPARED);
    $painter->fail_allocate = false;

    // Prepares cleanly
    expect($painter->prepare(new SurfaceGeometry(100, 80)))->toBeTrue()
        ->and($painter->status())->toBe(PaintingStatus::READY)
        ->and($painter->memory())->not->toBeNull()
        ->and($painter->geometry()->format)->toBe(PixelFormat::ARGB8888);

    // Refuses end and drawing calls while READY
    expect($painter->end())->toBeFalse();
    $painter->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000);
    expect($painter->calls)->toBeEmpty();

    // Begins frame, refuses nested begin() and prepare() while PAINTING
    expect($painter->begin())->toBeTrue()
        ->and($painter->status())->toBe(PaintingStatus::PAINTING)
        ->and($painter->begin())->toBeFalse()
        ->and($painter->prepare(new SurfaceGeometry(200, 100)))->toBeFalse()
        ->and($painter->status())->toBe(PaintingStatus::PAINTING);

    // Ends frame cleanly and returns to READY
    expect($painter->end())->toBeTrue()
        ->and($painter->status())->toBe(PaintingStatus::READY);

    // Releases cleanly back to UNPREPARED
    $painter->release();
    expect($painter->status())->toBe(PaintingStatus::UNPREPARED)
        ->and($painter->memory())->toBeNull()
        ->and($painter->geometry())->toBeNull()
        ->and($painter->targets_freed)->toBe(1);
});

it('produces identical calls for render() and manual begin/play/end', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24);
    $buffer->fillRect(10.0, 20.0, 30.0, 40.0, 0xFF << 24 | 0xFF0000);
    $buffer->finish();

    /** @var TestPainter $manual */
    $manual = $bridge->painter('manual');
    $manual->prepare(new SurfaceGeometry(100, 100));
    $manual->begin();
    $buffer->play($manual);
    $manual->end();

    /** @var TestPainter $rendered */
    $rendered = $bridge->painter('rendered');
    $rendered->prepare(new SurfaceGeometry(100, 100));
    expect($rendered->render($buffer))->toBeTrue();

    expect($rendered->calls)->toEqual($manual->calls);
});

it('computes the base transform for every scale and rotation', function () {
    $bridge = new TestPaintingBridge(test()->app);
    /** @var TestPainter $painter */
    $painter = $bridge->painter('transforms');

    $none = $painter->baseTransform(new SurfaceGeometry(200, 100, 2.0, null, Rotation::NONE));
    expect($none)->toEqual(new Matrix(2.0, 0.0, 0.0, 2.0, 0.0, 0.0));

    $quarter = $painter->baseTransform(new SurfaceGeometry(200, 100, 2.0, null, Rotation::QUARTER));
    expect($quarter)->toEqual(new Matrix(0.0, -2.0, 2.0, 0.0, 0.0, 100.0));

    $half = $painter->baseTransform(new SurfaceGeometry(200, 100, 2.0, null, Rotation::HALF));
    expect($half)->toEqual(new Matrix(-2.0, 0.0, 0.0, -2.0, 200.0, 100.0));

    $three_quarter = $painter->baseTransform(new SurfaceGeometry(200, 100, 2.0, null, Rotation::THREE_QUARTER));
    expect($three_quarter)->toEqual(new Matrix(0.0, 2.0, -2.0, 0.0, 200.0, 0.0));
});

it('walks a Path once however often it is drawn, and walks it again after release()', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestPainter $painter */
    $painter = $bridge->painter('paths');
    $painter->prepare(new SurfaceGeometry(100, 100));

    $path = (new PathBuilder())->rect(0.0, 0.0, 20.0, 20.0)->path();

    $painter->begin();
    $painter->fill($path, 0xFF << 24 | 0xFF0000);
    $painter->fill($path, 0xFF << 24 | 0x00FF00);
    $painter->fill($path, 0xFF << 24 | 0x0000FF);
    $painter->end();

    expect($painter->path_walks)->toBe(1);

    $painter->release();
    $painter->prepare(new SurfaceGeometry(100, 100));

    $painter->begin();
    $painter->fill($path, 0xFF << 24 | 0xFF0000);
    $painter->end();

    expect($painter->path_walks)->toBe(2);
});

it('falls back unsupported blend modes to NORMAL and logs each once', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();
    $log = test()->app->make('log');

    /** @var TestPainter $painter */
    $painter = $bridge->painter('blends');
    $painter->allowed_blend_modes = [BlendMode::NORMAL, BlendMode::MULTIPLY];
    $painter->prepare(new SurfaceGeometry(64, 64));

    $painter->begin();
    $painter->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000, BlendMode::ADD);
    $painter->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000, BlendMode::ADD);
    $painter->fillRect(0.0, 0.0, 10.0, 10.0, 0xFF << 24 | 0xFF0000, BlendMode::MULTIPLY);
    $painter->end();

    expect($painter->calls[1]['blend'])->toBe(BlendMode::NORMAL)
        ->and($painter->calls[2]['blend'])->toBe(BlendMode::NORMAL)
        ->and($painter->calls[3]['blend'])->toBe(BlendMode::MULTIPLY)
        ->and(count($log->warnings))->toBe(1)
        ->and($log->logged('ADD'))->toBeTrue();
});

it('skips unsupported image formats and logs each once', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();
    $log = test()->app->make('log');

    /** @var TestPainter $painter */
    $painter = $bridge->painter('images');
    $painter->prepare(new SurfaceGeometry(64, 64));

    $unsupported = new MemoryImage(8, 8, PixelFormat::RGB565, new PixelMemory(0x3000, 16));

    $painter->begin();
    $painter->drawImage($unsupported, new Rect(0, 0, 8, 8), new Rect(0, 0, 8, 8));
    $painter->drawImage($unsupported, new Rect(0, 0, 8, 8), new Rect(8, 0, 8, 8));
    $painter->end();

    $image_calls = array_filter($painter->calls, fn($c) => $c['op'] === 'drawImage');

    expect($image_calls)->toBeEmpty()
        ->and(count($log->warnings))->toBe(1)
        ->and($log->logged('RGB565'))->toBeTrue();
});

it('handles partial repaints, same-buffer skip, and whole-target fallback in repainted()', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24 | 0xFF0000);
    $buffer->finish();

    /** @var TestPainter $painter */
    $painter = $bridge->painter('partial');
    $painter->prepare(new SurfaceGeometry(200, 100, 2.0));

    // Full first render reports whole target in pixels
    expect($painter->render($buffer))->toBeTrue()
        ->and($painter->repainted())->toEqual([new Rect(0.0, 0.0, 200.0, 100.0)]);

    // Rendering the exact same buffer object with no changed rects paints nothing
    $calls_before = count($painter->calls);
    expect($painter->render($buffer))->toBeTrue()
        ->and(count($painter->calls))->toBe($calls_before)
        ->and($painter->repainted())->toBe([]);

    // Rendering with changed rects in points makes one pass clipped to them and reports pixels
    $painter->calls = [];
    expect($painter->render($buffer, new Rect(10.0, 5.0, 20.0, 15.0)))->toBeTrue()
        ->and($painter->calls[0]['op'])->toBe('begin')
        ->and($painter->calls[0]['changed_pixels'])->toEqual([new Rect(20.0, 10.0, 40.0, 30.0)])
        ->and($painter->repainted())->toEqual([new Rect(20.0, 10.0, 40.0, 30.0)]);

    // A painter that cannot confine repaints reports the whole target
    $painter->whole_target_repaint_only = true;
    expect($painter->render($buffer, new Rect(10.0, 5.0, 20.0, 15.0)))->toBeTrue()
        ->and($painter->repainted())->toEqual([new Rect(0.0, 0.0, 200.0, 100.0)]);
});
