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

/**
 * 'AVO' set at 20 with the font of $path under the given typography config: the text, and of its run the ink box, the
 * outline, and the mask at one byte and at four bytes a pixel.
 *
 * @param array<string, mixed> $typography
 * @return array{0: mixed, 1: mixed, 2: mixed, 3: mixed, 4: mixed}
 */
function endToEnd(string $path, array $typography): array
{
    topside(['typography' => $typography + ['files' => [$path]]]);
    $text = Typography::set('AVO', new Font(new FontRequest(['TopsideSans']), 20.0), 'en-US');
    $run = $text->runs()[0];

    return [$text, $run->box(), $run->outline(FillRule::NON_ZERO), $run->mask(1.0, MaskDepth::ONE_BYTE), $run->mask(1.0, MaskDepth::FOUR_BYTES)];
}

it('runs Typography::set() end to end with every php driver', function (): void {
    $path = otTempFile(buildEndToEndFont('TopsideSans'), '.ttf');

    try {
        [$text, $ink, $outline, $mask] = endToEnd($path, ['catalog' => 'php', 'shaper' => 'php', 'face' => 'php', 'typesetter' => 'php', 'rasterizer' => 'php']);

        // Advances: A (600, less 100 of kern) + V (600) + O (700) = 1800 units, at 20 to 1000 units 36. OS/2's
        // typographic metrics (fsSelection bit 7): ascent 800 and descent 200 are 16 and 4, line gap 100 is 2.
        expect($text->width)->toBe(36.0)
            ->and($text->height)->toBe(22.0)
            ->and($text->lines[0]->baseline)->toBe(16.0)
            ->and($ink)->not->toBeNull()
            ->and($outline)->not->toBeNull()
            ->and($mask)->not->toBeNull()
            ->and($mask->width)->toBeGreaterThan(0)
            ->and($mask->height)->toBeGreaterThan(0);
    } finally {
        @unlink($path);
    }
});

it('runs Typography::set() end to end under the shipped config, the c drivers, as the php drivers do byte for byte', function (): void {
    $path = otTempFile(buildEndToEndFont('TopsideSans'), '.ttf');

    try {
        [$phpText, $phpInk, $phpOutline, $phpMask, $phpMask4] = endToEnd($path, ['catalog' => 'php', 'shaper' => 'php', 'face' => 'php', 'typesetter' => 'php', 'rasterizer' => 'php']);
        // The shipped config: catalog, shaper and face 'c', typesetter and rasterizer 'auto', which is 'c' here.
        [$cText, $cInk, $cOutline, $cMask, $cMask4] = endToEnd($path, []);

        expect($cText->width)->toBe(36.0)
            ->and($cText->height)->toBe(22.0)
            ->and($cText->lines[0]->baseline)->toBe(16.0)
            ->and($cInk)->toBe($phpInk)
            ->and($cOutline->segments)->toBe($phpOutline->segments)
            ->and($cOutline->count)->toBe($phpOutline->count)
            ->and(FFI::memcmp(PHPMemory::at($cOutline->kinds, 'uint8_t'), PHPMemory::at($phpOutline->kinds, 'uint8_t'), $cOutline->segments))->toBe(0)
            ->and(FFI::memcmp(PHPMemory::at($cOutline->numbers, 'uint8_t'), PHPMemory::at($phpOutline->numbers, 'uint8_t'), $cOutline->count * 8))->toBe(0)
            ->and([$cMask->left, $cMask->top, $cMask->width, $cMask->height, $cMask->stride])
            ->toBe([$phpMask->left, $phpMask->top, $phpMask->width, $phpMask->height, $phpMask->stride])
            ->and(FFI::memcmp(PHPMemory::at($cMask->address, 'uint8_t'), PHPMemory::at($phpMask->address, 'uint8_t'), $cMask->stride * $cMask->height))->toBe(0)
            ->and(FFI::memcmp(PHPMemory::at($cMask4->address, 'uint8_t'), PHPMemory::at($phpMask4->address, 'uint8_t'), $cMask4->stride * $cMask4->height))->toBe(0);
    } finally {
        @unlink($path);
    }
})->skip(! extension_loaded('letters'), 'needs the letters extension for the c drivers');
