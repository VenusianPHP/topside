<?php

declare(strict_types=1);

use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\EInkColor;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Contracts\NutsAndBolts\ScanDirection;
use Surface\Contracts\Panels\EmbeddedICPanel;
use Surface\Contracts\Panels\PanelException;
use Surface\Engines\FrameResponse;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\ChannelPalette;
use Surface\NutsAndBolts\ChannelSpec;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Panels\ColorTFTPanel;
use Surface\Panels\MonochromePanel;
use Surface\Panels\PanelIC;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Panels\ArrayOnlyChip;
use Venusian\Topside\Tests\Fakes\Panels\FakeChip;
use Venusian\Topside\Tests\Fakes\Panels\FakeRefreshingChip;
use Venusian\Topside\Tests\Fakes\Panels\SilentChip;

/** Where the frame's memory begins; the spans are read against it. */
const PANEL_MEMORY = 4096;

function panelOf(object $chip): PanelIC
{
    return new class($chip) extends PanelIC {};
}

function panelColor(int $bits = 16): FormatSpec
{
    return new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::from($bits));
}

function panelRows(): FormatSpec
{
    return new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1);
}

function panelPages(): FormatSpec
{
    return new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1);
}

/** A response whose frame is memory of $format, $width by $height, $stride bytes a row, with $changed changed. */
function panelResponse(FormatSpec $format, int $width, int $height, int $stride, array $changed): FrameResponse
{
    $memory = new PixelMemory(PANEL_MEMORY, $width, $height, $stride, $format, new stdClass);

    return new FrameResponse(new FakeFrame([PixelMemory::class], $width, $height, memory: $memory), FrameOutcome::DRAWN, $changed, []);
}

describe('PanelIC', function (): void {
    it('is a target of the embedded panel kind', function (): void {
        expect(panelOf(new FakeChip(panelColor())))->toBeInstanceOf(EmbeddedICPanel::class);
    });

    it('hands out a surface of the chip\'s size, scale 1, that lends nothing and wants the chip\'s format', function (): void {
        $format = panelColor(12);
        $surface = panelOf(new FakeChip($format, 6, 4))->surface();

        expect($surface->size())->toBe([6, 4])
            ->and($surface->scale())->toBe(1.0)
            ->and($surface->lends())->toBe([])
            ->and($surface->formats())->toBe([$format]);
    });

    describe('refuses', function (): void {
        it('a chip that does not state its format', function (): void {
            expect(fn () => panelOf(new SilentChip))->toThrow(PanelException::class, 'does not state the pixel format its bytes are in');
        });

        it('a chip that does not send from memory', function (): void {
            expect(fn () => panelOf(new ArrayOnlyChip(panelColor())))->toThrow(PanelException::class, 'does not send from memory');
        });

        it('a chip that takes planes', function (): void {
            $planes = new FormatSpec(
                PixelFormat::PLANAR,
                BitDepth::B1,
                palette: new ChannelPalette(new ChannelSpec(EInkColor::BLACK->value, inverted: true), new ChannelSpec(EInkColor::RED->value)),
            );

            expect(fn () => panelOf(new FakeChip($planes)))
                ->toThrow(PanelException::class, "The chip takes '{$planes->describe()}', which is planes: a panel does not send more than one plane to its chip.");
        });

        it('a frame in another format than the chip\'s', function (): void {
            $panel = panelOf(new FakeChip(panelColor(), 8, 4));

            expect(fn () => $panel->present(panelResponse(panelColor(12), 8, 4, 12, [[0, 0, 8, 4]])))
                ->toThrow(PanelException::class, "The chip takes '16-bit rows, high byte first' and the frame is in '12-bit rows, high byte first'.");
        });

        it('a frame of another size than the panel', function (): void {
            $panel = panelOf(new FakeChip(panelColor(), 8, 4));

            expect(fn () => $panel->present(panelResponse(panelColor(), 8, 5, 16, [[0, 0, 8, 5]])))
                ->toThrow(PanelException::class, 'The panel is 8 by 4 pixels and the frame is 8 by 5.');
        });

        it('a frame whose rows are closer than a row of the panel', function (): void {
            $panel = panelOf(new FakeChip(panelColor(), 8, 4));

            expect(fn () => $panel->present(panelResponse(panelColor(), 8, 4, 15, [[0, 0, 8, 4]])))
                ->toThrow(PanelException::class, "The frame's rows are 15 bytes apart and one row of the panel takes 16.");
        });
    });

    describe('presents', function (): void {
        it('a whole frame as one span, whole, and never through the array path', function (): void {
            $chip = new FakeChip(panelColor(), 8, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 4, 16, [[0, 0, 8, 4]]));

            expect($chip->sent)->toBe([['origin_x' => 0, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY, 64]], 'frame_width' => 8, 'frame_height' => 4]])
                ->and($chip->transmitted)->toBe(0);
        });

        it('a region as one span for each row, from the rect\'s column', function (): void {
            $chip = new FakeChip(panelColor(), 8, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 4, 16, [[2, 1, 3, 2]]));

            expect($chip->sent)->toBe([['origin_x' => 2, 'origin_y' => 1, 'spans' => [[PANEL_MEMORY + 16 + 4, 6], [PANEL_MEMORY + 32 + 4, 6]], 'frame_width' => 3, 'frame_height' => 2]]);
        });

        it('a frame whose stride is wider than its row, one span for each row, never joined across the gap', function (): void {
            $chip = new FakeChip(panelColor(), 8, 3);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 3, 24, [[0, 0, 8, 3]]));

            expect($chip->sent[0]['spans'])->toBe([[PANEL_MEMORY, 16], [PANEL_MEMORY + 24, 16], [PANEL_MEMORY + 48, 16]]);
        });

        it('rows of the full width that follow each other as one span', function (): void {
            $chip = new FakeChip(panelColor(), 4, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 4, 4, 8, [[0, 1, 4, 2]]));

            expect($chip->sent[0]['spans'])->toBe([[PANEL_MEMORY + 8, 16]]);
        });

        it('a region grown to whole pages of vertical pages', function (): void {
            $chip = new FakeChip(panelPages(), 8, 16);

            panelOf($chip)->present(panelResponse(panelPages(), 8, 16, 8, [[1, 5, 2, 6]]));

            expect($chip->sent)->toBe([['origin_x' => 1, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY + 1, 2], [PANEL_MEMORY + 8 + 1, 2]], 'frame_width' => 2, 'frame_height' => 16]]);
        });

        it('a region inside one page as that page', function (): void {
            $chip = new FakeChip(panelPages(), 8, 16);

            panelOf($chip)->present(panelResponse(panelPages(), 8, 16, 8, [[2, 3, 3, 2]]));

            expect($chip->sent)->toBe([['origin_x' => 2, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY + 2, 3]], 'frame_width' => 3, 'frame_height' => 8]]);
        });

        it('a region grown to whole byte columns of 1-bit rows', function (): void {
            $chip = new FakeChip(panelRows(), 16, 4);

            panelOf($chip)->present(panelResponse(panelRows(), 16, 4, 2, [[3, 1, 6, 2]]));

            expect($chip->sent)->toBe([['origin_x' => 0, 'origin_y' => 1, 'spans' => [[PANEL_MEMORY + 2, 4]], 'frame_width' => 16, 'frame_height' => 2]]);
        });

        it('a region grown past the last column of a panel that is not a whole number of bytes wide, to the panel\'s edge', function (): void {
            $chip = new FakeChip(panelRows(), 10, 2);

            panelOf($chip)->present(panelResponse(panelRows(), 10, 2, 2, [[9, 0, 1, 1]]));

            expect($chip->sent)->toBe([['origin_x' => 8, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY + 1, 1]], 'frame_width' => 2, 'frame_height' => 1]]);
        });

        it('12-bit color from the column its pair of pixels starts at', function (): void {
            $chip = new FakeChip(panelColor(12), 8, 2);

            panelOf($chip)->present(panelResponse(panelColor(12), 8, 2, 12, [[3, 0, 1, 1]]));

            expect($chip->sent)->toBe([['origin_x' => 2, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY + 3, 3]], 'frame_width' => 2, 'frame_height' => 1]]);
        });

        it('a rect clipped to the panel', function (): void {
            $chip = new FakeChip(panelColor(), 8, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 4, 16, [[-3, -2, 6, 5], [6, 2, 10, 10]]));

            expect($chip->sent)->toBe([
                ['origin_x' => 0, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY, 6], [PANEL_MEMORY + 16, 6], [PANEL_MEMORY + 32, 6]], 'frame_width' => 3, 'frame_height' => 3],
                ['origin_x' => 6, 'origin_y' => 2, 'spans' => [[PANEL_MEMORY + 32 + 12, 4], [PANEL_MEMORY + 48 + 12, 4]], 'frame_width' => 2, 'frame_height' => 2],
            ]);
        });

        it('nothing for a rect that lies outside the panel, and no refresh for it', function (): void {
            $chip = new FakeRefreshingChip(panelColor(), 8, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 4, 16, [[8, 0, 2, 2], [0, 4, 2, 2], [0, 0, 0, 3]]));

            expect($chip->sent)->toBe([])
                ->and($chip->refreshed)->toBe([]);
        });

        it('a rect that is already grown as the same spans and the same call as the rect it grows from', function (): void {
            $ungrown = new FakeChip(panelPages(), 8, 16);
            $grown = new FakeChip(panelPages(), 8, 16);
            $rows_ungrown = new FakeChip(panelRows(), 16, 4);
            $rows_grown = new FakeChip(panelRows(), 16, 4);

            panelOf($ungrown)->present(panelResponse(panelPages(), 8, 16, 8, [[1, 5, 2, 6]]));
            panelOf($grown)->present(panelResponse(panelPages(), 8, 16, 8, [[1, 0, 2, 16]]));
            panelOf($rows_ungrown)->present(panelResponse(panelRows(), 16, 4, 2, [[3, 1, 6, 2]]));
            panelOf($rows_grown)->present(panelResponse(panelRows(), 16, 4, 2, [[0, 1, 16, 2]]));

            expect($grown->sent)->toBe($ungrown->sent)
                ->and($rows_grown->sent)->toBe($rows_ungrown->sent);
        });

        it('rows in the order a format that scans bottom to top stores them', function (): void {
            $bottom_first = new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16, ScanDirection::BOTTOM_TO_TOP);
            $whole = new FakeChip($bottom_first, 8, 4);
            $top = new FakeChip($bottom_first, 8, 4);
            $middle = new FakeChip($bottom_first, 8, 4);

            panelOf($whole)->present(panelResponse($bottom_first, 8, 4, 32, [[0, 0, 8, 4]]));
            panelOf($top)->present(panelResponse($bottom_first, 8, 4, 32, [[0, 0, 8, 1]]));
            panelOf($middle)->present(panelResponse($bottom_first, 8, 4, 32, [[2, 1, 2, 2]]));

            expect($whole->sent[0]['spans'])->toBe([[PANEL_MEMORY, 16], [PANEL_MEMORY + 32, 16], [PANEL_MEMORY + 64, 16], [PANEL_MEMORY + 96, 16]])
                ->and($top->sent[0]['spans'])->toBe([[PANEL_MEMORY + 96, 16]])
                ->and($middle->sent[0]['spans'])->toBe([[PANEL_MEMORY + 32 + 4, 4], [PANEL_MEMORY + 64 + 4, 4]]);
        });

        it('each rect on its own, in the order given', function (): void {
            $chip = new FakeChip(panelColor(), 8, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 4, 16, [[4, 3, 1, 1], [0, 0, 1, 1]]));

            expect(array_column($chip->sent, 'origin_x'))->toBe([4, 0])
                ->and($chip->sent[1]['spans'])->toBe([[PANEL_MEMORY, 2]]);
        });

        it('refreshes a chip that shows only on command, once, after the rects', function (): void {
            $chip = new FakeRefreshingChip(panelColor(), 8, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 4, 16, [[0, 0, 2, 2], [4, 2, 2, 2]]));

            expect($chip->events)->toBe(['send', 'send', 'refresh']);
        });

        it('a chip that shows what it is sent with no refresh', function (): void {
            $chip = new FakeChip(panelColor(), 8, 4);

            panelOf($chip)->present(panelResponse(panelColor(), 8, 4, 16, [[0, 0, 8, 4]]));

            expect($chip->sent)->toHaveCount(1);
        });
    });
});

function kindFormat(string $kind): FormatSpec
{
    return match ($kind) {
        'rows' => new FormatSpec(PixelFormat::MONO_HORIZONTAL, BitDepth::B1),
        'pages' => new FormatSpec(PixelFormat::MONO_VERTICAL_PAGE, BitDepth::B1),
        'gray4' => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B4),
        'gray8' => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B8),
        'color12' => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B12),
        'color16' => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16),
        'color18' => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B18),
        'color24' => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B24),
        'color32' => FormatSpec::named('rgba-straight'),
    };
}

describe('MonochromePanel', function (): void {
    it('takes a chip whose pixels are one bit, and presents as a panel does', function (string $kind, int $stride): void {
        $format = kindFormat($kind);
        $chip = new FakeRefreshingChip($format, 8, 8);

        (new MonochromePanel($chip))->present(panelResponse($format, 8, 8, $stride, [[0, 0, 8, 8]]));

        expect($chip->sent)->toBe([['origin_x' => 0, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY, 8]], 'frame_width' => 8, 'frame_height' => 8]])
            ->and($chip->events)->toBe(['send', 'refresh']);
    })->with(['1-bit rows' => ['rows', 1], '1-bit vertical pages' => ['pages', 8]]);

    it('refuses a chip whose pixels are more than one bit', function (string $kind): void {
        $format = kindFormat($kind);

        expect(fn () => new MonochromePanel(new FakeChip($format)))
            ->toThrow(PanelException::class, MonochromePanel::class." is not for a chip that takes '{$format->describe()}'.");
    })->with(['gray4', 'gray8', 'color12', 'color16', 'color18', 'color24', 'color32']);
});

describe('ColorTFTPanel', function (): void {
    it('takes a chip whose pixels are color rows, and presents as a panel does', function (string $kind, int $row): void {
        $format = kindFormat($kind);
        $chip = new FakeChip($format, 4, 2);

        (new ColorTFTPanel($chip))->present(panelResponse($format, 4, 2, $row, [[0, 0, 4, 2]]));

        expect($chip->sent)->toBe([['origin_x' => 0, 'origin_y' => 0, 'spans' => [[PANEL_MEMORY, $row * 2]], 'frame_width' => 4, 'frame_height' => 2]]);
    })->with(['12-bit' => ['color12', 6], '16-bit' => ['color16', 8], '18-bit' => ['color18', 12], '24-bit' => ['color24', 12]]);

    it('refuses a chip whose pixels are not color rows', function (string $kind): void {
        $format = kindFormat($kind);

        expect(fn () => new ColorTFTPanel(new FakeChip($format)))
            ->toThrow(PanelException::class, ColorTFTPanel::class." is not for a chip that takes '{$format->describe()}'.");
    })->with(['rows', 'pages', 'gray4', 'gray8', 'color32']);
});
