<?php

use Surface\Displays\WiredPanel;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use Venusian\Topside\Tests\Fixtures\Displays\TestPanel;
use Venusian\Topside\Tests\Fixtures\Displays\OffThreadTestPanel;
use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;

/*
 * No test in this file reaches a bus: TestPanel keeps what it is sent.
 */

/**
 * @return array{WiredPanel, PixelSurface}
 */
function wired(TestPanel $panel): array
{
    $display = new WiredPanel(test()->app, $panel, 'round');
    $display->queueSurface($surface = new PixelSurface());

    expect($display->open())->toBeTrue();

    return [$display, $surface];
}

it('attaches its surface with the panel\'s size and format, and lends nothing', function (PanelLayout $layout, PixelFormat $format) {
    [, $surface] = wired($panel = new TestPanel(8, 16, $layout));

    expect([$surface->geometry()->width, $surface->geometry()->height])->toBe([8, 16])
        ->and($surface->geometry()->format)->toBe($format)
        ->and($surface->backing()->memory)->toBeNull()
        ->and($surface->backing()->handle)->toBeNull()
        ->and($panel->switched)->toBe([true]);
})->with([
    [PanelLayout::RGB565_HIGH_BYTE_FIRST, PixelFormat::RGB565_BE],
    [PanelLayout::MONO_PAGES, PixelFormat::R1_PAGES],
    [PanelLayout::BGR888, PixelFormat::RGB888],
]);

it('sends a whole frame as one span, and a change as a span for each of its rows', function () {
    [$display, $surface] = wired($panel = new TestPanel());
    $frame = new PixelMemory(0x1000, 16);

    expect($display->showPixels($surface, $frame))->toBeTrue()
        ->and($display->showPixels($surface, $frame, new Rect(2.4, 3.0, 3.0, 2.0)))->toBeTrue()
        ->and($panel->sent)->toBe([
            ['window' => [0, 0, 8, 16], 'spans' => [[0x1000, 256]]],
            ['window' => [2, 3, 4, 2], 'spans' => [[0x1000 + 3 * 16 + 4, 8], [0x1000 + 4 * 16 + 4, 8]]],
        ]);
});

it('sends whole pages to a panel whose bytes are eight rows of a column', function () {
    [$display, $surface] = wired($panel = new TestPanel(8, 16, PanelLayout::MONO_PAGES));

    // Rows 5 to 10 touch both pages, and a row of bytes is wider than the panel.
    $display->showPixels($surface, new PixelMemory(0x1000, 12), new Rect(2.0, 5.0, 3.0, 5.0));

    expect($panel->sent)->toBe([
        ['window' => [2, 0, 3, 16], 'spans' => [[0x1002, 3], [0x100E, 3]]],
    ]);
});

it('sends nothing for a change that is not on the panel', function () {
    [$display, $surface] = wired($panel = new TestPanel());

    expect($display->showPixels($surface, new PixelMemory(0x1000, 16), new Rect(30.0, 0.0, 4.0, 4.0)))->toBeTrue()
        ->and($panel->sent)->toBe([]);
});

it('turns the panel off on close', function () {
    [$display, $surface] = wired($panel = new TestPanel());
    $display->close();

    expect($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($display->opened())->toBeFalse()
        ->and($panel->switched)->toBe([true, false]);
});

it('refuses a layout no surface has, and says a frame the bus refused was not shown', function () {
    $display = new WiredPanel(test()->app, new TestPanel(8, 16, PanelLayout::RGB666_PADDED), 'deep');
    $display->queueSurface(new PixelSurface());

    expect($display->open())->toBeFalse()
        ->and($display->opened())->toBeFalse()
        ->and(test()->app->make('log')->logged('rgb666-padded'))->toBeTrue();

    [$display, $surface] = wired($panel = new TestPanel());
    $panel->refuses = true;

    expect($display->showPixels($surface, new PixelMemory(0x1000, 16)))->toBeFalse()
        ->and(test()->app->make('log')->logged('the bus stopped answering'))->toBeTrue();
});

/*
 * A panel sent off the calling thread reads real memory, so these frames are real: sixteen bytes a
 * row, each byte its own place in the frame, or that place and a mark for a later frame.
 */

/**
 * @return array{PixelMemory, Closure(int): string} a frame of 256 bytes, and what its bytes should be
 */
function frame(int $mark = 0): array
{
    $address = posi_mem_alloc(256);
    $bytes = implode('', array_map(fn (int $at): string => chr(($at + $mark) & 0xFF), range(0, 255)));
    posi_mem_write($address, $bytes);

    return [new PixelMemory($address, 16), $bytes];
}

it('sends a panel that can take it off the calling thread from memory of its own, and returns at once', function () {
    [$display, $surface] = wired($panel = new OffThreadTestPanel(testLoop()));
    [$frame, $bytes] = frame();

    expect($display->showPixels($surface, $frame))->toBeTrue()
        ->and($panel->sent)->toBe([])
        ->and($panel->queued)->toHaveCount(1)
        ->and($panel->queued[0]['window'])->toBe([0, 0, 8, 16])
        ->and($panel->queued[0]['bytes'])->toBe($bytes)
        ->and($panel->queued[0]['spans'][0][0])->not->toBe($frame->address);

    posi_mem_free($frame->address);
});

it('keeps what changes while a frame is on its way, and sends it as one frame when that one has arrived', function () {
    [$display, $surface] = wired($panel = new OffThreadTestPanel(testLoop()));
    [$first] = frame();
    [$second, $newest] = frame(100);

    $display->showPixels($surface, $first);
    $display->showPixels($surface, $second, new Rect(0.0, 0.0, 8.0, 1.0));
    $display->showPixels($surface, $second, new Rect(0.0, 4.0, 8.0, 2.0));

    expect($panel->queued)->toHaveCount(1);

    $panel->deliver();

    expect($panel->queued)->toHaveCount(3)
        ->and($panel->queued[1]['window'])->toBe([0, 0, 8, 1])
        ->and($panel->queued[1]['bytes'])->toBe(substr($newest, 0, 16))
        ->and($panel->queued[2]['window'])->toBe([0, 4, 8, 2])
        ->and($panel->queued[2]['bytes'])->toBe(substr($newest, 64, 32));

    posi_mem_free($first->address);
    posi_mem_free($second->address);
});

it('sends all of the display when more changed meanwhile than is worth sending apart', function () {
    [$display, $surface] = wired($panel = new OffThreadTestPanel(testLoop()));
    [$frame, $bytes] = frame();

    $display->showPixels($surface, $frame);

    foreach (range(0, 8) as $row) {
        $display->showPixels($surface, $frame, new Rect(0.0, (float) $row, 8.0, 1.0));
    }

    $panel->deliver();

    expect($panel->queued)->toHaveCount(2)
        ->and($panel->queued[1]['window'])->toBe([0, 0, 8, 16])
        ->and($panel->queued[1]['bytes'])->toBe($bytes);

    posi_mem_free($frame->address);
});

it('delivers what a worker refused on the calling thread, and sends there from then on', function () {
    [$display, $surface] = wired($panel = new OffThreadTestPanel(testLoop()));
    [$frame] = frame();

    $display->showPixels($surface, $frame, new Rect(0.0, 2.0, 8.0, 1.0));
    $panel->refuse(new CircuitException('the pool runs its workers as processes'));

    expect($panel->sent)->toHaveCount(1)
        ->and($panel->sent[0]['window'])->toBe([0, 2, 8, 1])
        ->and(test()->app->make('log')->logged('the pool runs its workers as processes'))->toBeTrue();

    $display->showPixels($surface, $frame, new Rect(0.0, 3.0, 8.0, 1.0));

    expect($panel->queued)->toHaveCount(1)
        ->and($panel->sent)->toHaveCount(2)
        ->and($panel->sent[1]['spans'])->toBe([[$frame->address + 48, 16]]);

    posi_mem_free($frame->address);
});

it('sends on the calling thread to a panel that says it cannot be sent off it as it is connected', function () {
    $panel = new OffThreadTestPanel(testLoop());
    $panel->can = false;
    [$display, $surface] = wired($panel);
    [$frame] = frame();

    $display->showPixels($surface, $frame);

    expect($panel->queued)->toBe([])
        ->and($panel->sent)->toBe([['window' => [0, 0, 8, 16], 'spans' => [[$frame->address, 256]]]]);

    posi_mem_free($frame->address);
});

it('waits for the frame on its way before it turns the panel off, and drops what waited', function () {
    $loop = testLoop();
    [$display, $surface] = wired($panel = new OffThreadTestPanel($loop));
    [$frame] = frame();

    $display->showPixels($surface, $frame);
    $display->showPixels($surface, $frame, new Rect(0.0, 0.0, 8.0, 1.0));

    // The worker finishes while close() waits.
    $timer = $loop->every(0.01, function () use ($panel, &$timer): void {
        $timer->cancel();
        $panel->deliver();
    }, 'worker');
    $display->close();

    expect($panel->queued)->toHaveCount(1)
        ->and($panel->owed)->toBe([])
        ->and($panel->switched)->toBe([true, false]);

    posi_mem_free($frame->address);
});

