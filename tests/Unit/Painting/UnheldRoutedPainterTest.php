<?php

use Surface\Drawing\CommandBuffer;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Venusian\Topside\Tests\Fixtures\Painting\Routing\HeldPaintingWorker;

/*
 * A routed painter asked for something without waiting. The worker here answers nothing until the
 * test lets a call go, so each test reads what the painter did while an answer was still owed. No
 * thread is started and nothing is timed.
 */

function unheldFrame(): CommandBuffer
{
    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24 | 0x336699);
    $buffer->finish();

    return $buffer;
}

it('is made without waiting for its worker to attach it', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);

    new RoutedPainter('main', $worker, $loop);

    expect($worker->calls)->toBe(['attaching'])
        ->and($worker->holds('attaching'))->toBe(1);
});

it('prepares by promise, and is left as it was until that is answered', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $preparing = $routed->preparing(new SurfaceGeometry(32, 32));

    expect($worker->calls)->toBe(['attaching', 'preparing'])
        ->and($preparing->settled())->toBeFalse()
        ->and($routed->memory())->toBeNull()
        ->and($routed->geometry())->toBeNull();

    $worker->letGo('preparing', new PixelMemory(0x2000, 128));

    expect($loop->await($preparing))->toBeTrue()
        ->and($routed->memory())->toEqual(new PixelMemory(0x2000, 128))
        ->and($routed->geometry())->toEqual(new SurfaceGeometry(32, 32, 1.0, PixelFormat::ARGB8888));
});

it('answers false for a prepare the painter refused, and keeps the target it had', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $first = $routed->preparing(new SurfaceGeometry(32, 32));
    $worker->letGo('preparing', new PixelMemory(0x2000, 128));
    $loop->await($first);

    $refused = $routed->preparing(new SurfaceGeometry(64, 64));
    $worker->letGo('preparing', null);

    expect($loop->await($refused))->toBeFalse()
        ->and($routed->memory())->toEqual(new PixelMemory(0x2000, 128))
        ->and($routed->geometry())->toEqual(new SurfaceGeometry(32, 32, 1.0, PixelFormat::ARGB8888));
});

it('sends a frame submitted while a prepare is owed behind it', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $preparing = $routed->preparing(new SurfaceGeometry(32, 32));
    $frame = $routed->submit(unheldFrame());

    expect($worker->calls)->toBe(['attaching', 'preparing', 'render'])
        ->and($preparing->settled())->toBeFalse()
        ->and($frame->settled())->toBeFalse()
        ->and($routed->inFlight())->toBeTrue();

    $worker->letGo('preparing', new PixelMemory(0x2000, 128));
    $worker->letGo('render', new PaintingFrameResult(true));

    expect($loop->await($preparing))->toBeTrue()
        ->and($loop->await($frame)->ok)->toBeTrue()
        ->and($routed->inFlight())->toBeFalse();
});

it('hands a shader set by promise', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $taking = $routed->takingShaders(new ShaderSet('plain'));

    expect($worker->calls)->toBe(['attaching', 'takingShaders'])
        ->and($taking->settled())->toBeFalse();

    $worker->letGo('takingShaders', true);

    expect($loop->await($taking))->toBeTrue();
});

it('lets go by promise, and holds nothing from the moment it is asked', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $preparing = $routed->preparing(new SurfaceGeometry(32, 32));
    $worker->letGo('preparing', new PixelMemory(0x2000, 128));
    $loop->await($preparing);

    $in_flight = $routed->submit(unheldFrame());
    $waiting = $routed->submit(unheldFrame());
    $releasing = $routed->releasing();

    expect($worker->calls)->toBe(['attaching', 'preparing', 'render', 'releasing'])
        ->and($releasing->settled())->toBeFalse()
        ->and($routed->memory())->toBeNull()
        ->and($routed->geometry())->toBeNull()
        ->and($loop->await($waiting)->dropped)->toBeTrue();

    $worker->letGo('render', new PaintingFrameResult(true));
    $worker->letGo('releasing', true);

    expect($loop->await($in_flight)->ok)->toBeTrue()
        ->and($loop->await($releasing))->toBeTrue();
});
