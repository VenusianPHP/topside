<?php

use Surface\Displays\WiredPanel;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use Venusian\Topside\Tests\Fixtures\Displays\TestPanel;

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
