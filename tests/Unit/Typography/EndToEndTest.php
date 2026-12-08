<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\FontRequest;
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
        // The shipped config: every driver 'auto', which is 'c' here.
        [$cText, $cInk, $cOutline, $cMask, $cMask4] = endToEnd($path, []);

        expect($cText->width)->toBe(36.0)
            ->and($cText->height)->toBe(22.0)
            ->and($cText->lines[0]->baseline)->toBe(16.0)
            ->and($cInk)->toBe($phpInk)
            ->and($cOutline->segments)->toBe($phpOutline->segments)
            ->and($cOutline->count)->toBe($phpOutline->count)
            ->and(bytesAt($cOutline->kinds, $cOutline->segments))->toBe(bytesAt($phpOutline->kinds, $cOutline->segments))
            ->and(bytesAt($cOutline->numbers, $cOutline->count * 8))->toBe(bytesAt($phpOutline->numbers, $cOutline->count * 8))
            ->and([$cMask->left, $cMask->top, $cMask->width, $cMask->height, $cMask->stride])
            ->toBe([$phpMask->left, $phpMask->top, $phpMask->width, $phpMask->height, $phpMask->stride])
            ->and(bytesAt($cMask->address, $cMask->stride * $cMask->height))->toBe(bytesAt($phpMask->address, $cMask->stride * $cMask->height))
            ->and(bytesAt($cMask4->address, $cMask4->stride * $cMask4->height))->toBe(bytesAt($phpMask4->address, $cMask4->stride * $cMask4->height));
    } finally {
        @unlink($path);
    }
})->skip(! extension_loaded('letters'), 'needs the letters extension for the c drivers');

it('keeps the kerning across a change of paint, and has none across a change of font', function (string $driver): void {
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    $path = otTempFile(buildEndToEndFont('TopsideSans'), '.ttf');

    try {
        topside(['typography' => array_fill_keys(['catalog', 'shaper', 'face', 'breaker', 'orderer', 'typesetter', 'rasterizer'], $driver) + ['files' => [$path]]]);
        $font = new Font(new FontRequest(['TopsideSans']), 20.0);
        $painted = Typography::setStyled(Typography::styled($font)->add('A')->add('VO', paint: new Color(1.0, 0.0, 0.0)));
        $sized = Typography::setStyled(Typography::styled($font)->add('A')->add('VO', $font->at(40.0)));

        // A is 600 less 100 of kern at 20: the V starts at 10. At 40 the V and O are 1300 units, 52, after an A of 12.
        expect([$painted->width, $painted->height, $painted->lines[0]->placed[1]->left])->toBe([36.0, 22.0, 10.0])
            ->and(valueAt($painted->runs()[1]->memory()->positions, 'double'))->toBe(10.0)
            ->and([$sized->width, $sized->height, $sized->lines[0]->placed[1]->left])->toBe([64.0, 44.0, 12.0]);
    } finally {
        @unlink($path);
    }
})->with(['php', 'c']);
