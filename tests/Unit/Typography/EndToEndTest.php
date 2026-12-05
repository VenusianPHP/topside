<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\NutsAndBolts\FontRequest;
use Surface\Typography\Drivers\PHP\PHPMemory;
use Surface\Typography\Font;
use Surface\Typography\Typography;

function buildEndToEndFont(string $family): string
{
    $gl = otGlyfLoca([
        '',
        otBoxGlyph(50, 0, 450, 700),    // 'A'
        otBoxGlyph(100, 0, 500, 500),   // 'V'
        otArchGlyph(300, 800, 600),     // 'O'
    ]);
    // OpenType kern: A(1) + V(2) => -100
    $kern = otU16(0).otU16(1)
        .otU16(0).otU16(20).otU16(0x0001)
        .otU16(1).otU16(6).otU16(0).otU16(0)
        .otU16(1).otU16(2).otU16(-100);

    return otSfnt([
        'head' => otHead(1000),
        'maxp' => otMaxp(4),
        'hhea' => otHhea(800, -200, 100, 4),
        'OS/2' => otOs2(400, 0x0080, 800, -200, 100, 800, 200),
        'hmtx' => otU16(500).otU16(0).otU16(600).otU16(0).otU16(600).otU16(0).otU16(700).otU16(0),
        'name' => otName([1 => $family]),
        'cmap' => otCmap4([
            [ord('A'), ord('A'), 1],
            [ord('O'), ord('O'), 3],
            [ord('V'), ord('V'), 2],
        ]),
        'kern' => $kern,
        'glyf' => $gl['glyf'],
        'loca' => $gl['loca'],
    ]);
}

it('runs Typography::set() end to end under shipped defaults (c) and pure php with byte-for-byte identical output', function (): void {
    $path = otTempFile(buildEndToEndFont('TopsideSans'), '.ttf');

    try {
        // Pure-PHP pipeline (runs with or without ext-letters)
        topside([
            'typography' => [
                'catalog' => 'php',
                'shaper' => 'php',
                'face' => 'php',
                'typesetter' => 'php',
                'rasterizer' => 'php',
                'files' => [$path],
            ],
        ]);
        $font = new Font(new FontRequest(['TopsideSans']), 20.0);
        $phpText = Typography::set('AVO', $font, 'en-US');
        $phpRun = $phpText->runs()[0];
        $phpInk = $phpRun->box();
        $phpOutline = $phpRun->outline(FillRule::NON_ZERO);
        $phpMask = $phpRun->mask(1.0, MaskDepth::ONE_BYTE);
        $phpMask4 = $phpRun->mask(1.0, MaskDepth::FOUR_BYTES);

        // Advances: A(600 - 100 kern = 500) + V(600) + O(700) = 1800 font units @ 20/1000 = 36.0 drawing units
        expect($phpText->width)->toBe(36.0)
            ->and($phpText->height)->toBe(22.0)
            ->and($phpText->lines[0]->baseline)->toBe(16.0)
            ->and($phpInk)->not->toBeNull()
            ->and($phpOutline)->not->toBeNull()
            ->and($phpMask)->not->toBeNull()
            ->and($phpMask->width)->toBeGreaterThan(0)
            ->and($phpMask->height)->toBeGreaterThan(0);

        if (! extension_loaded('letters')) {
            return;
        }

        // Shipped defaults from config/typography.php (catalog='c', shaper='c', face='c', typesetter='auto', rasterizer='auto')
        topside(['typography' => ['files' => [$path]]]);
        $cText = Typography::set('AVO', $font, 'en-US');
        $cRun = $cText->runs()[0];
        $cInk = $cRun->box();
        $cOutline = $cRun->outline(FillRule::NON_ZERO);
        $cMask = $cRun->mask(1.0, MaskDepth::ONE_BYTE);
        $cMask4 = $cRun->mask(1.0, MaskDepth::FOUR_BYTES);

        expect($cText->width)->toBe($phpText->width)
            ->and($cText->height)->toBe($phpText->height)
            ->and($cText->lines[0]->baseline)->toBe($phpText->lines[0]->baseline)
            ->and($cInk)->toBe($phpInk)
            ->and($cOutline->segments)->toBe($phpOutline->segments)
            ->and($cOutline->count)->toBe($phpOutline->count)
            ->and(FFI::memcmp(
                PHPMemory::at($cOutline->kinds, 'uint8_t'),
                PHPMemory::at($phpOutline->kinds, 'uint8_t'),
                $cOutline->segments,
            ))->toBe(0)
            ->and(FFI::memcmp(
                PHPMemory::at($cOutline->numbers, 'uint8_t'),
                PHPMemory::at($phpOutline->numbers, 'uint8_t'),
                $cOutline->count * 8,
            ))->toBe(0)
            ->and([$cMask->left, $cMask->top, $cMask->width, $cMask->height, $cMask->stride])
            ->toBe([$phpMask->left, $phpMask->top, $phpMask->width, $phpMask->height, $phpMask->stride])
            ->and(FFI::memcmp(
                PHPMemory::at($cMask->address, 'uint8_t'),
                PHPMemory::at($phpMask->address, 'uint8_t'),
                $cMask->stride * $cMask->height,
            ))->toBe(0)
            ->and(FFI::memcmp(
                PHPMemory::at($cMask4->address, 'uint8_t'),
                PHPMemory::at($phpMask4->address, 'uint8_t'),
                $cMask4->stride * $cMask4->height,
            ))->toBe(0);
    } finally {
        @unlink($path);
    }
});
