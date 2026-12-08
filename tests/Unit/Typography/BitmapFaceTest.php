<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\Typography\Font;
use Surface\Typography\Typography;

/*
| A face of strikes alone, 'EBLC' with 'EBDT', the same cases for the c and the php face. Every image is written here bit
| by bit, and every pixel expected is read off those bits. A row of strikeRows() is a character a pixel: '.' for 0, else
| the value in hex.
*/

/** Glyph 1 of most cases: 3 by 2 pixels, rows 1.1 and .1., 1 bit a pixel, byte-aligned (format 1). */
function strikeCross(): string
{
    // Rows 101 and 010, each in a byte of its own: 1010 0000, 0100 0000.
    return otSmallMetrics(2, 3, 1, 5, 4)."\xA0\x40";
}

/**
 * A font file of its own holding $bytes, removed after the test; with no bytes, the files written and forgotten.
 *
 * @return string|list<string>
 */
function strikeFile(?string $bytes = null): string|array
{
    static $paths = [];
    if (is_null($bytes)) {
        [$written, $paths] = [$paths, []];

        return $written;
    }

    return $paths[] = otTempFile($bytes);
}

/**
 * The face the driver opens over a font file of strikes, written to a file of its own that is gone when the test is.
 *
 * @param list<array<string, mixed>> $strikes
 * @param array<string, string> $more
 */
function strikeFace(string $driver, array $strikes, int $glyphs = 8, array $more = []): FontFace
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    $path = strikeFile(otSbitFont($glyphs, $strikes, $more));

    return app('typography.faces')->driver($driver)->face(new FontSource($path));
}

/** A face of one strike at 10 pixels per em, its subtables given, 1 bit a pixel unless said. */
function oneStrikeFace(string $driver, array $subtables, int $depth = 1, array $line = [8, -2, 8, -2], int $glyphs = 8): FontFace
{
    return strikeFace($driver, [otSbitStrike(10, $depth, $subtables, $line)], $glyphs);
}

/** @return list<string> */
function strikeRows(?GlyphMask $mask): array
{
    if (is_null($mask)) {
        return [];
    }
    $bytes = bytesAt($mask->address, $mask->stride * ($mask->height - 1) + $mask->width);
    $rows = [];
    for ($y = 0; $y < $mask->height; $y++) {
        $row = '';
        for ($x = 0; $x < $mask->width; $x++) {
            $v = ord($bytes[$y * $mask->stride + $x]);
            $row .= $v === 0 ? '.' : dechex($v);
        }
        $rows[] = $row;
    }

    return $rows;
}

/** The refusal's message, the face's key put as "<key>". */
function strikeRefusal(Closure $ask, ?FontFace $face = null): string
{
    try {
        $ask();
    } catch (TypographyException $refusal) {
        return is_null($face) ? $refusal->getMessage() : str_replace($face->source()->key(), '<key>', $refusal->getMessage());
    }

    return 'no refusal';
}

afterEach(function (): void {
    foreach (strikeFile() as $path) {
        @unlink($path);
    }
});

it('answers a face of strikes alone as one with no outlines, its sizes the strikes\' pixels per em', function (string $driver): void {
    // Three strikes; the third has 0 pixels per em across, which FreeType does not answer as a size.
    $sub = [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])];
    $face = strikeFace($driver, [otSbitStrike(12, 1, $sub), otSbitStrike(10, 1, $sub), otSbitStrike(16, 1, $sub, ppemX: 0)], 4);

    expect([$face->outlines(), $face->sizes(), $face->glyphCount(), $face->unitsPerEm(), $face->outline(1)])
        ->toBe([false, [12.0, 10.0], 4, 1000, null]);
})->with(['c', 'php']);

it('answers a strike\'s line as FreeType sets it, with no line gap', function (string $driver, array $line, array $metrics): void {
    $m = oneStrikeFace($driver, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])], line: $line)->metrics(10.0);

    expect([$m->ascent, $m->descent, $m->lineGap])->toBe($metrics);
})->with(['c', 'php'])->with([
    'its ascender and descender' => [[8, -2, 8, -2], [8.0, 2.0, 0.0]],
    // A descender above 0 is taken below the baseline when the least a glyph reaches is below it.
    'a descender of the wrong sign' => [[8, 2, 8, -3], [8.0, 2.0, 0.0]],
    'a descender of the wrong sign, glyphs above the baseline' => [[8, 2, 8, 1], [8.0, -2.0, 0.0]],
    // Both 0: the most and least a glyph reaches, or the pixels per em above the baseline when those are 0 too.
    'none, glyphs reaching 7 and -3' => [[0, 0, 7, -3], [7.0, 3.0, 0.0]],
    'none at all' => [[0, 0, 0, 0], [10.0, 0.0, 0.0]],
    // A line of no height: the pixels per em, all of it above the descender.
    'no height' => [[4, 4, 0, 0], [4.0, 6.0, 0.0]],
]);

it('reads a 1-bit glyph byte-aligned and bit-aligned, as a byte a pixel placed from its bearings', function (string $driver): void {
    // Format 2 keeps the rows 101 and 010 bit after bit: 1010 10(00) = 0xA8.
    $face = oneStrikeFace($driver, [
        otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()]),
        otSbitSubtable(2, 2, 1, 2, [2 => otSmallMetrics(2, 3, 1, 5, 4)."\xA8"]),
    ]);
    $one = $face->mask(1, 10.0);
    $oneRows = strikeRows($one);

    expect([$oneRows, $one->left, $one->top, $one->stride, $one->depth, $one->full])->toBe([['1.1', '.1.'], 1, -5, 3, MaskDepth::ONE_BYTE, 1])
        ->and(strikeRows($face->mask(2, 10.0)))->toBe(['1.1', '.1.']);
})->with(['c', 'php']);

it('reads a format 2 image as long as a byte-aligned one, and not a bit-aligned one, as byte-aligned', function (string $driver): void {
    // 3 by 2 bit-aligned is 1 byte and byte-aligned 2; two bytes given are read as rows of their own, as FreeType reads
    // them (ttsbit.c:1076-1101).
    $face = oneStrikeFace($driver, [otSbitSubtable(1, 1, 1, 2, [1 => otSmallMetrics(2, 3, 1, 5, 4)."\xA0\x40"])]);

    expect(strikeRows($face->mask(1, 10.0)))->toBe(['1.1', '.1.']);
})->with(['c', 'php']);

it('keeps each pixel\'s value as the font has it, full coverage the most its bit depth holds', function (string $driver, int $depth, string $bytes, int $width, string $row, int $full): void {
    $mask = oneStrikeFace($driver, [otSbitSubtable(1, 1, 1, 2, [1 => otSmallMetrics(1, $width, 0, 1, $width).$bytes])], $depth)->mask(1, 10.0);
    $rows = strikeRows($mask);

    expect([$rows, $mask->full])->toBe([[$row], $full]);
})->with(['c', 'php'])->with([
    // 11 01 10(00): 3, 1, 2.
    '2 bits' => [2, "\xD8", 3, '312', 3],
    // 1111 1000 0001(0000): 15, 8, 1.
    '4 bits' => [4, "\xF8\x10", 3, 'f81', 15],
    '8 bits' => [8, "\xFF\x80", 2, 'ff80', 255],
]);

it('finds an image through each index format', function (string $driver): void {
    // Glyphs 3 and 4 share metrics in index format 2, glyph 5 is in a sparse array (format 4), glyphs 6 and 7 share
    // metrics in a sparse list (format 5); format 5 images are bit-aligned with no metrics of their own. Glyph 2 is in
    // format 3, 16-bit offsets.
    $shared = otBigMetrics(1, 2, 0, 1, 3);
    $face = oneStrikeFace($driver, [
        otSbitSubtable(2, 2, 3, 1, [2 => strikeCross()]),
        otSbitSubtable(3, 4, 2, 5, [3 => "\x80", 4 => "\x40"], $shared),
        otSbitSubtable(5, 5, 4, 6, [5 => otBigMetrics(1, 1, 0, 1, 2)."\x80"]),
        otSbitSubtable(6, 7, 5, 5, [6 => "\xC0", 7 => "\x40"], $shared),
    ]);

    expect(array_map(static fn (int $g): array => strikeRows($face->mask($g, 10.0)), [2, 3, 4, 5, 6, 7]))
        ->toBe([['1.1', '.1.'], ['1.'], ['.1'], ['1'], ['11'], ['.1']]);
})->with(['c', 'php']);

it('answers null for a glyph the strike has no image for, and for an image of no pixels', function (string $driver): void {
    // Glyph 2 is left out of its range (equal offsets); glyph 3 is in no range; glyph 4 is an image of 0 by 0.
    $face = oneStrikeFace($driver, [
        otSbitSubtable(1, 2, 1, 1, [1 => strikeCross()]),
        otSbitSubtable(4, 4, 1, 1, [4 => otSmallMetrics(0, 0, 0, 0, 3)]),
    ]);

    expect([$face->mask(2, 10.0), $face->mask(3, 10.0), $face->mask(4, 10.0)])->toBe([null, null, null]);
})->with(['c', 'php']);

it('puts a composite together from its components at their offsets in pixels', function (string $driver): void {
    // Glyph 3, format 9, 10 by 3: glyph 1 at (0, 0) and at (5, 1). Glyph 4, format 8, 4-bit, 4 by 1: glyph 2 (two
    // pixels, 15 and 8) at (1, 0). OpenType gives an offset in pixels.
    $one = oneStrikeFace($driver, [
        otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()]),
        otSbitSubtable(3, 3, 1, 9, [3 => otBigMetrics(3, 10, 0, 3, 10).otU16(2).otU16(1).pack('c2', 0, 0).otU16(1).pack('c2', 5, 1)]),
    ]);
    $four = oneStrikeFace($driver, [
        otSbitSubtable(2, 2, 1, 2, [2 => otSmallMetrics(1, 2, 0, 1, 2)."\xF8"]),
        otSbitSubtable(4, 4, 1, 8, [4 => otSmallMetrics(1, 4, 0, 1, 4)."\0".otU16(1).otU16(2).pack('c2', 1, 0)]),
    ], 4);

    expect(strikeRows($one->mask(3, 10.0)))->toBe(['1.1.......', '.1...1.1..', '......1...'])
        ->and(strikeRows($four->mask(4, 10.0)))->toBe(['.f8.']);
})->with(['c', 'php']);

it('puts a bit-aligned component at a pixel that is not a whole byte, every row whole', function (string $driver): void {
    // Glyph 1, format 2, 3 by 3, rows 110 111 101: bits 1101 1110 1(000 0000). Glyph 2 places it at (2, 0).
    $face = oneStrikeFace($driver, [
        otSbitSubtable(1, 1, 1, 2, [1 => otSmallMetrics(3, 3, 0, 3, 3)."\xDE\x80"]),
        otSbitSubtable(2, 2, 1, 9, [2 => otBigMetrics(3, 6, 0, 3, 6).otU16(1).otU16(1).pack('c2', 2, 0)]),
    ]);

    expect(strikeRows($face->mask(2, 10.0)))->toBe(['..11..', '..111.', '..1.1.']);
})->with(['c', 'php']);

it('refuses what a strike cannot answer, in the same words', function (string $driver, Closure $ask, string $refusal): void {
    $face = $ask($driver);

    expect(strikeRefusal(static fn () => $face[1]($face[0]), $face[0]))->toBe($refusal);
})->with(['c', 'php'])->with([
    'a size the face has no strike of' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])]), fn (FontFace $f) => $f->mask(1, 11.5)],
        'Cannot read <key>: The face has the sizes 10, not 11.5.',
    ],
    'metrics at such a size' => [
        fn (string $d) => [strikeFace($d, [otSbitStrike(10, 1, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])]), otSbitStrike(16, 1, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])])]), fn (FontFace $f) => $f->metrics(12.0)],
        'Cannot read <key>: The face has the sizes 10, 16, not 12.',
    ],
    'a glyph past the face\'s' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])], glyphs: 2), fn (FontFace $f) => $f->mask(2, 10.0)],
        'Cannot read <key>: The face has 2 glyphs; there is no glyph 2.',
    ],
    // The image says 3 by 2 byte-aligned, two bytes, and has one.
    'an image shorter than its pixels' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(1, 1, 1, 1, [1 => otSmallMetrics(2, 3, 0, 2, 3)."\xA0"])]), fn (FontFace $f) => $f->mask(1, 10.0)],
        'Cannot read <key>: Glyph 1\'s bitmap ends before its image\'s bytes do.',
    ],
    'an image format OpenType has not' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(1, 1, 1, 4, [1 => strikeCross()])]), fn (FontFace $f) => $f->mask(1, 10.0)],
        'Cannot read <key>: Glyph 1\'s bitmap is in image format 4, which is not one of OpenType\'s.',
    ],
    'a PNG image' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(1, 1, 1, 17, [1 => otSmallMetrics(1, 1, 0, 1, 1).otU32(0)])]), fn (FontFace $f) => $f->mask(1, 10.0)],
        'Cannot read <key>: Glyph 1\'s bitmap is a PNG image (format 17), which a face reads in stage 11.',
    ],
    'a color strike' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])], 32), fn (FontFace $f) => $f->mask(1, 10.0)],
        'Cannot read <key>: Glyph 1\'s bitmap is in color, 32 bits a pixel, which a face reads in stage 11.',
    ],
    'a bit depth not 1, 2, 4 or 8' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])], 3), fn (FontFace $f) => $f->mask(1, 10.0)],
        'Cannot read <key>: Glyph 1\'s strike has a bit depth of 3, not 1, 2, 4 or 8.',
    ],
    'a component the strike has no image for' => [
        fn (string $d) => [oneStrikeFace($d, [otSbitSubtable(2, 2, 1, 9, [2 => otBigMetrics(1, 1, 0, 1, 1).otU16(1).otU16(5).pack('c2', 0, 0)])]), fn (FontFace $f) => $f->mask(2, 10.0)],
        'Cannot read <key>: Glyph 2\'s bitmap names a component the strike has no image for.',
    ],
    'a component placed outside its glyph' => [
        fn (string $d) => [oneStrikeFace($d, [
            otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()]),
            otSbitSubtable(2, 2, 1, 9, [2 => otBigMetrics(2, 3, 0, 2, 3).otU16(1).otU16(1).pack('c2', 1, 0)]),
        ]), fn (FontFace $f) => $f->mask(2, 10.0)],
        'Cannot read <key>: Glyph 2\'s bitmap places an image outside the glyph\'s.',
    ],
    'a missing glyph in a face with no hmtx' => [
        fn (string $d) => [strikeFace($d, [otSbitStrike(10, 1, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])])], 4, ['hmtx' => '']), fn (FontFace $f) => $f->mask(3, 10.0)],
        'Cannot read <key>: Glyph 3 has no image in its strike, and the face no \'hmtx\' to give it as an empty glyph.',
    ],
]);

it('refuses pixels of a face with outlines, which has no sizes', function (string $driver): void {
    $gl = otGlyfLoca(['', otBoxGlyph(0, 0, 100, 100)]);
    $path = strikeFile(otSfnt(['head' => otHead(1000), 'maxp' => otMaxp(2), 'hhea' => otHhea(), 'glyf' => $gl['glyf'], 'loca' => $gl['loca']]));
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    $face = app('typography.faces')->driver($driver)->face(new FontSource($path));

    expect([$face->sizes(), strikeRefusal(fn () => $face->mask(1, 10.0), $face)])
        ->toBe([[], 'The face <key> scales its outlines; it has no pixel sizes.']);
})->with(['c', 'php']);

it('refuses a face with neither outlines nor a strike, and one of color strikes, in the same words', function (string $driver): void {
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    // A location table whose strike has 0 pixels per em both ways; and a 'CBLC' face, which is stage 11's.
    $none = strikeFile(otSbitFont(2, [otSbitStrike(0, 1, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])])]));
    $tables = otSbitTables([otSbitStrike(10, 1, [otSbitSubtable(1, 1, 1, 1, [1 => strikeCross()])])]);
    $color = strikeFile(otSfnt(['CBLC' => $tables['EBLC'], 'CBDT' => $tables['EBDT'], 'head' => otHead(1000), 'maxp' => otMaxp(2), 'hhea' => otHhea()]));
    $faces = app('typography.faces')->driver($driver);

    expect(strikeRefusal(fn () => $faces->face(new FontSource($none))))
        ->toBe("Cannot open {$none}#0: Face 0 has none of the glyph tables a face reads: 'glyf' with 'loca', 'CFF ', 'CFF2', or 'EBLC' with 'EBDT' holding a strike.")
        ->and(strikeRefusal(fn () => $faces->face(new FontSource($color))))
        ->toBe("Cannot open {$color}#0: Face 0 has its glyphs as color bitmaps ('CBLC' or 'sbix'), which a face reads in stage 11.");
})->with(['c', 'php']);

it('sets a text in a bitmap face end to end, its run drawn from the font\'s pixels', function (string $driver): void {
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    // 'A' is glyph 1, the cross; 'B' glyph 2, a 2 by 1 bar of 4-bit pixels in a second strike at 12. Each advances 500
    // of 1000 units, so 5 pixels at 10.
    $path = strikeFile(otSbitFont(3, [
        otSbitStrike(10, 1, [otSbitSubtable(1, 2, 1, 1, [1 => strikeCross(), 2 => otSmallMetrics(1, 2, 0, 1, 5)."\xC0"])]),
        otSbitStrike(12, 4, [otSbitSubtable(1, 1, 1, 2, [1 => otSmallMetrics(1, 1, 0, 1, 6)."\xF0"])]),
    ], ['name' => otName([1 => 'TopsidePixels']), 'cmap' => otCmap4([[ord('A'), ord('B'), 1]])]));
    topside(['typography' => ['files' => [$path], 'catalog' => $driver, 'shaper' => $driver, 'face' => $driver, 'typesetter' => $driver, 'rasterizer' => $driver]]);

    $text = Typography::set('AB', new Font(new FontRequest(['TopsidePixels']), 10.0), 'en-US');
    $mask = $text->runs()[0]->mask(1.0, MaskDepth::ONE_BYTE);

    // The strike's line is 8 above and 2 below. The cross lies at (1, 8 - 5) = (1, 3), the bar at (5, 8 - 1) = (5, 7).
    expect([$text->width, $text->height, $text->lines[0]->baseline])->toBe([10.0, 10.0, 8.0])
        ->and(maskBox($mask))->toBe([1, 3, 6, 5])
        ->and([pixelAt($mask, 0, 0), pixelAt($mask, 1, 0), pixelAt($mask, 1, 1), pixelAt($mask, 4, 4), pixelAt($mask, 5, 4)])->toBe([255, 0, 255, 255, 255])
        ->and(strikeRefusal(fn () => Typography::set('A', new Font(new FontRequest(['TopsidePixels']), 11.0))))
        ->toBe("The face {$path}#0 has the sizes 10, 12, not 11. Bytes 0 up to 1 are in that font.");
})->with(['c', 'php']);
