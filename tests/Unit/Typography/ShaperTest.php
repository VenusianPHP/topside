<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Drivers\PHP\PHPMemory;

function makeShaper(string $driver): FontShaper
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    topside(['typography' => ['shaper' => $driver]]);

    return app('typography.shapers')->driver($driver)->shaper();
}

function otHmtx(array $advances): string
{
    $out = '';
    foreach ($advances as $adv) {
        $out .= otU16($adv).otU16(0);
    }

    return $out;
}

function otCoverage(array $glyphs): string
{
    $out = otU16(1).otU16(count($glyphs));
    foreach ($glyphs as $g) {
        $out .= otU16($g);
    }

    return $out;
}

/**
 * @param array<string, list<int>> $features
 * @param list<array{type: int, flag?: int, subtables: list<string>}> $lookups
 */
function otLayoutTable(array $features, array $lookups, string $script = 'DFLT'): string
{
    $featCount = count($features);
    $langSys = otU16(0).otU16(0xFFFF).otU16($featCount);
    for ($i = 0; $i < $featCount; $i++) {
        $langSys .= otU16($i);
    }
    $scriptTable = otU16(4).otU16(0).$langSys;
    $scriptList = otU16(1).$script.otU16(8).$scriptTable;

    $featRecs = '';
    $featBodies = '';
    $featHdr = 2 + $featCount * 6;
    foreach ($features as $tag => $indices) {
        $featRecs .= $tag.otU16($featHdr + strlen($featBodies));
        $body = otU16(0).otU16(count($indices));
        foreach ($indices as $li) {
            $body .= otU16($li);
        }
        $featBodies .= $body;
    }
    $featureList = otU16($featCount).$featRecs.$featBodies;

    $lookupCount = count($lookups);
    $lookupOffs = '';
    $lookupBodies = '';
    $lookupHdr = 2 + $lookupCount * 2;
    foreach ($lookups as $lkp) {
        $lookupOffs .= otU16($lookupHdr + strlen($lookupBodies));
        $subCount = count($lkp['subtables']);
        $subHdr = 6 + $subCount * 2;
        $subOffs = '';
        $subBodies = '';
        foreach ($lkp['subtables'] as $st) {
            $subOffs .= otU16($subHdr + strlen($subBodies));
            $subBodies .= $st;
        }
        $lookupBodies .= otU16($lkp['type']).otU16($lkp['flag'] ?? 0).otU16($subCount).$subOffs.$subBodies;
    }
    $lookupList = otU16($lookupCount).$lookupOffs.$lookupBodies;

    $scriptOff = 10;
    $featOff = $scriptOff + strlen($scriptList);
    $lookupOff = $featOff + strlen($featureList);

    return otU16(1).otU16(0).otU16($scriptOff).otU16($featOff).otU16($lookupOff)
        .$scriptList.$featureList.$lookupList;
}

/**
 * Unpacks a ShapedRun's contiguous memory arrays via FFI::string.
 *
 * @return array{glyphs: list<int>, clusters: list<int>, xAdvances: list<int>, yAdvances: list<int>, xOffsets: list<int>, yOffsets: list<int>}
 */
function unpackRun(ShapedRun $run): array
{
    $m = $run->memory();
    $n = $m->count;
    if ($n === 0) {
        return ['glyphs' => [], 'clusters' => [], 'xAdvances' => [], 'yAdvances' => [], 'xOffsets' => [], 'yOffsets' => []];
    }
    $bytes = $n * 4;

    return [
        'glyphs' => array_values(unpack('L*', FFI::string(PHPMemory::at($m->glyphs, 'uint8_t'), $bytes))),
        'clusters' => array_values(unpack('L*', FFI::string(PHPMemory::at($m->clusters, 'uint8_t'), $bytes))),
        'xAdvances' => array_values(unpack('l*', FFI::string(PHPMemory::at($m->xAdvances, 'uint8_t'), $bytes))),
        'yAdvances' => array_values(unpack('l*', FFI::string(PHPMemory::at($m->yAdvances, 'uint8_t'), $bytes))),
        'xOffsets' => array_values(unpack('l*', FFI::string(PHPMemory::at($m->xOffsets, 'uint8_t'), $bytes))),
        'yOffsets' => array_values(unpack('l*', FFI::string(PHPMemory::at($m->yOffsets, 'uint8_t'), $bytes))),
    ];
}

function assertRunsIdentical(ShapedRun $a, ShapedRun $b): void
{
    $ma = $a->memory();
    $mb = $b->memory();
    expect($a->from())->toBe($b->from())
        ->and($a->to())->toBe($b->to())
        ->and($a->count())->toBe($b->count())
        ->and($ma->unit)->toBe($mb->unit);
    if ($ma->count === 0) {
        return;
    }
    $len = $ma->count * 4;
    expect(FFI::memcmp(PHPMemory::at($ma->glyphs, 'uint8_t'), PHPMemory::at($mb->glyphs, 'uint8_t'), $len))->toBe(0)
        ->and(FFI::memcmp(PHPMemory::at($ma->clusters, 'uint8_t'), PHPMemory::at($mb->clusters, 'uint8_t'), $len))->toBe(0)
        ->and(FFI::memcmp(PHPMemory::at($ma->xAdvances, 'uint8_t'), PHPMemory::at($mb->xAdvances, 'uint8_t'), $len))->toBe(0)
        ->and(FFI::memcmp(PHPMemory::at($ma->yAdvances, 'uint8_t'), PHPMemory::at($mb->yAdvances, 'uint8_t'), $len))->toBe(0)
        ->and(FFI::memcmp(PHPMemory::at($ma->xOffsets, 'uint8_t'), PHPMemory::at($mb->xOffsets, 'uint8_t'), $len))->toBe(0)
        ->and(FFI::memcmp(PHPMemory::at($ma->yOffsets, 'uint8_t'), PHPMemory::at($mb->yOffsets, 'uint8_t'), $len))->toBe(0);
}

function buildRichShapingFont(): string
{
    // Glyphs: 0=.notdef, 1='f', 2='i', 3='fi', 4='a', 5=U+0301, 6='x', 7='y', 8=U+05D0, 9=U+05D1, 10=UVS alt for 'a'
    $segs = [
        [ord('a'), ord('a'), 4],
        [ord('f'), ord('f'), 1],
        [ord('i'), ord('i'), 2],
        [ord('x'), ord('x'), 6],
        [ord('y'), ord('y'), 7],
        [0x0301, 0x0301, 5],
        [0x05D0, 0x05D1, 8],
        [0xFFFF, 0xFFFF, 0],
    ];
    $c = count($segs);
    $e = $s = $d = $r = '';
    foreach ($segs as [$st, $en, $g]) {
        $e .= otU16($en);
        $s .= otU16($st);
        $d .= otU16($st === 0xFFFF ? 1 : (($g - $st) & 0xFFFF));
        $r .= otU16(0);
    }
    $fmt4 = otU16(4).otU16(16 + $c * 8).otU16(0).otU16($c * 2).otU16(2).otU16(0).otU16(0).$e.otU16(0).$s.$d.$r;
    // Format 14 UVS: 'a' + U+FE0E -> glyph 10
    $nonDef = otU32(1).substr(otU32(ord('a')), 1).otU16(10);
    $fmt14 = otU16(14).otU32(21 + strlen($nonDef)).otU32(1)
        .substr(otU32(0x00FE0E), 1).otU32(0).otU32(21).$nonDef;
    $cmap = otU16(0).otU16(2)
        .otU16(3).otU16(1).otU32(20)
        .otU16(0).otU16(5).otU32(20 + strlen($fmt4))
        .$fmt4.$fmt14;

    // fvar + HVAR (+150 font units on glyph 4 at wght=900)
    $fvar = otFvar([['wght', 400.0, 400.0, 900.0]]);
    $regionList = otU16(1).otU16(1).otU16(0).otU16(0x4000).otU16(0x4000);
    $deltas = '';
    for ($g = 0; $g < 11; $g++) {
        $deltas .= otU16($g === 4 ? 150 : 0);
    }
    $ivsData = otU16(11).otU16(1).otU16(1).otU16(0).$deltas;
    $ivs = otU16(1).otU32(12).otU16(1).otU32(12 + strlen($regionList)).$regionList.$ivsData;
    $hvar = otU16(1).otU16(0).otU32(20).otU32(0).otU32(0).otU32(0).$ivs;

    // GDEF: glyph 3 = Ligature(2), glyph 4 = Base(1), glyph 5 = Mark(3)
    $gdef = otU16(1).otU16(0).otU16(12).otU16(0).otU16(0).otU16(0)
        .otU16(1).otU16(3).otU16(3).otU16(2).otU16(1).otU16(3);

    // GSUB: ligature f+i->fi (type 4) + extension single x->y (type 7 -> type 1 fmt 2)
    $cov1 = otCoverage([1]);
    $ligSet = otU16(1).otU16(4).otU16(3).otU16(2).otU16(2);
    $ligSub = otU16(1).otU16(8).otU16(1).otU16(8 + strlen($cov1)).$cov1.$ligSet;
    $cov6 = otCoverage([6]);
    $singleSub = otU16(2).otU16(8).otU16(1).otU16(7).$cov6;
    $extSub = otU16(1).otU16(1).otU32(8).$singleSub;
    $gsub = otLayoutTable(['liga' => [0], 'calt' => [1]], [
        ['type' => 4, 'subtables' => [$ligSub]],
        ['type' => 7, 'subtables' => [$extSub]],
    ]);

    // GPOS: pair y+a (-50) + mark-to-base acute on a
    $cov7 = otCoverage([7]);
    $pairSet = otU16(1).otU16(4).otU16(-50);
    $pairSub = otU16(1).otU16(12).otU16(0x0004).otU16(0).otU16(1).otU16(12 + strlen($cov7)).$cov7.$pairSet;

    $mCov = otCoverage([5]);
    $bCov = otCoverage([4]);
    $mArr = otU16(1).otU16(0).otU16(6).otU16(1).otU16(100).otU16(500);
    $bArr = otU16(1).otU16(4).otU16(1).otU16(300).otU16(700);
    $mCovOff = 12;
    $bCovOff = $mCovOff + strlen($mCov);
    $mArrOff = $bCovOff + strlen($bCov);
    $bArrOff = $mArrOff + strlen($mArr);
    $m2bSub = otU16(1).otU16($mCovOff).otU16($bCovOff).otU16(1).otU16($mArrOff).otU16($bArrOff)
        .$mCov.$bCov.$mArr.$bArr;

    $gpos = otLayoutTable(['kern' => [0], 'mark' => [1]], [
        ['type' => 2, 'subtables' => [$pairSub]],
        ['type' => 4, 'subtables' => [$m2bSub]],
    ]);

    $advances = [500, 400, 300, 650, 600, 0, 500, 520, 550, 620, 700];
    $gl = otGlyfLoca(array_fill(0, count($advances), otBoxGlyph(0, 0, 400, 600)));

    return otSfnt([
        'head' => otHead(1000),
        'maxp' => otMaxp(count($advances)),
        'hhea' => otHhea(800, -200, 0, count($advances)),
        'hmtx' => otHmtx($advances),
        'cmap' => $cmap,
        'fvar' => $fvar,
        'HVAR' => $hvar,
        'GDEF' => $gdef,
        'GSUB' => $gsub,
        'GPOS' => $gpos,
        'glyf' => $gl['glyf'],
        'loca' => $gl['loca'],
    ]);
}

describe('the c and php shaper drivers', function (): void {
    it('shapes GSUB, GPOS, HVAR, cmap format 14 UVS, subrange clusters, and RTL', function (string $driver): void {
        $shaper = makeShaper($driver);
        $path = otTempFile(buildRichShapingFont(), '.ttf');
        $source = new FontSource($path, 0, ['wght' => 900.0]);

        try {
            // Subrange "fixa\u{0301}" inside "Zfixa\u{0301}Z" (from=1, to=7)
            $para = "Zfixa\u{0301}Z";
            $run = $shaper->shape($para, 1, 7, $source, 100.0, TextDirection::LEFT_TO_RIGHT, null, 'en-US');
            $data = unpackRun($run);

            // fi(3) adv=650, y(7) adv=520-50=470, a(4) adv=600+150=750, acute(5) adv=0 xOff=300-100-750=-550 yOff=200
            expect($run->from())->toBe(1)
                ->and($run->to())->toBe(7)
                ->and($data['glyphs'])->toBe([3, 7, 4, 5])
                ->and($data['clusters'])->toBe([1, 3, 4, 5])
                ->and($data['xAdvances'])->toBe([65 * 65536, 47 * 65536, 75 * 65536, 0])
                ->and($data['xOffsets'])->toBe([0, 0, 0, -55 * 65536])
                ->and($data['yOffsets'])->toBe([0, 0, 0, 20 * 65536]);

            // UVS: "a\u{FE0E}" -> glyph 10
            $uvs = $shaper->shape("a\u{FE0E}", 0, 4, $source, 100.0, TextDirection::LEFT_TO_RIGHT, 'Latn', '');
            expect(unpackRun($uvs)['glyphs'])->toBe([10])
                ->and(unpackRun($uvs)['xAdvances'])->toBe([70 * 65536]);

            // RTL: "\u{05D0}\u{05D1}" -> reversed [9, 8] with clusters [2, 0]
            $hebrew = "\u{05D0}\u{05D1}";
            $rtl = $shaper->shape($hebrew, 0, strlen($hebrew), $source, 100.0, TextDirection::RIGHT_TO_LEFT, null, '');
            expect(unpackRun($rtl)['glyphs'])->toBe([9, 8])
                ->and(unpackRun($rtl)['clusters'])->toBe([2, 0]);

            // Empty range
            $empty = $shaper->shape('abc', 2, 2, $source, 16.0, TextDirection::LEFT_TO_RIGHT, null, '');
            expect($empty->count())->toBe(0)->and($empty->from())->toBe(2)->and($empty->to())->toBe(2);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('falls back to legacy OpenType and Apple kern when GPOS kern is absent', function (string $driver): void {
        $shaper = makeShaper($driver);
        $cmap = otCmap4([[ord('A'), ord('B'), 1]]);
        $gl = otGlyfLoca(['', '', '']);
        $otKern = otU16(0).otU16(1)
            .otU16(0).otU16(20).otU16(0x0001)
            .otU16(1).otU16(6).otU16(0).otU16(0)
            .otU16(1).otU16(2).otU16(-80);
        $aatKern = otU32(0x00010000).otU32(1)
            .otU32(22).otU16(0x0000).otU16(0)
            .otU16(1).otU16(6).otU16(0).otU16(0)
            .otU16(1).otU16(2).otU16(-120);

        $p1 = otTempFile(otSfnt(['head' => otHead(1000), 'maxp' => otMaxp(3), 'hhea' => otHhea(800, -200, 0, 3), 'hmtx' => otHmtx([500, 600, 600]), 'cmap' => $cmap, 'kern' => $otKern, 'glyf' => $gl['glyf'], 'loca' => $gl['loca']]), '.ttf');
        $p2 = otTempFile(otSfnt(['head' => otHead(1000), 'maxp' => otMaxp(3), 'hhea' => otHhea(800, -200, 0, 3), 'hmtx' => otHmtx([500, 600, 600]), 'cmap' => $cmap, 'kern' => $aatKern, 'glyf' => $gl['glyf'], 'loca' => $gl['loca']]), '.ttf');

        try {
            $r1 = $shaper->shape('AB', 0, 2, new FontSource($p1), 100.0, TextDirection::LEFT_TO_RIGHT, null, '');
            $r2 = $shaper->shape('AB', 0, 2, new FontSource($p2), 100.0, TextDirection::LEFT_TO_RIGHT, null, '');

            expect(unpackRun($r1)['xAdvances'])->toBe([52 * 65536, 60 * 65536])
                ->and(unpackRun($r2)['xAdvances'])->toBe([48 * 65536, 60 * 65536]);
        } finally {
            @unlink($p1);
            @unlink($p2);
        }
    })->with(['c', 'php']);

    it('agrees bit for bit between c and php shaper drivers', function (): void {
        if (! extension_loaded('letters')) {
            test()->markTestSkipped('The letters extension is not loaded.');
        }
        $c = makeShaper('c');
        $php = makeShaper('php');
        $path = otTempFile(buildRichShapingFont(), '.ttf');
        $source = new FontSource($path, 0, ['wght' => 775.5]);

        try {
            $para = "Zfixa\u{0301}a\u{FE0E}Z";
            assertRunsIdentical(
                $c->shape($para, 1, strlen($para) - 1, $source, 37.25, TextDirection::LEFT_TO_RIGHT, null, 'en-US'),
                $php->shape($para, 1, strlen($para) - 1, $source, 37.25, TextDirection::LEFT_TO_RIGHT, null, 'en-US'),
            );

            $hebrew = "\u{05D0}\u{05D1}";
            assertRunsIdentical(
                $c->shape($hebrew, 0, strlen($hebrew), $source, 23.75, TextDirection::RIGHT_TO_LEFT, null, 'he'),
                $php->shape($hebrew, 0, strlen($hebrew), $source, 23.75, TextDirection::RIGHT_TO_LEFT, null, 'he'),
            );
        } finally {
            @unlink($path);
        }
    });

    it('refuses invalid ranges, invalid sizes, and unreadable files', function (string $driver): void {
        $shaper = makeShaper($driver);
        $path = otTempFile(buildRichShapingFont(), '.ttf');
        $source = new FontSource($path);

        try {
            expect(fn () => $shaper->shape('abc', 0, 5, $source, 16.0, TextDirection::LEFT_TO_RIGHT, null, ''))
                ->toThrow(TypographyException::class)
                ->and(fn () => $shaper->shape('abc', 0, 3, $source, 0.0, TextDirection::LEFT_TO_RIGHT, null, ''))
                ->toThrow(TypographyException::class)
                ->and(fn () => $shaper->shape('abc', 0, 3, new FontSource('/nonexistent/font.ttf'), 16.0, TextDirection::LEFT_TO_RIGHT, null, ''))
                ->toThrow(TypographyException::class);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);
});

/*
| The steps of the c shaper, each checked against both drivers with numbers worked by hand from the fixture's bytes.
| Unless a case says otherwise, an em is 1000 units and the size 1000, so a value of v units is v * 65536.
*/

/** @var list<string> the font files a case wrote, taken away after it */
$GLOBALS['shpFiles'] = [];

/** A font file of the bytes, taken away after the case. */
function shpFile(string $bytes): string
{
    $path = otTempFile($bytes);
    $GLOBALS['shpFiles'][] = $path;

    return $path;
}

/**
 * A font of empty glyphs with the advances given, the cmap given, and more tables.
 *
 * @param list<int> $advances
 * @param array<string, string> $more
 */
function shpFont(array $advances, string $cmap, array $more = []): string
{
    $n = count($advances);
    $gl = otGlyfLoca(array_fill(0, $n, ''));

    return otSfnt(array_merge([
        'head' => otHead(1000),
        'maxp' => otMaxp($n),
        'hhea' => otHhea(800, -200, 0, $n),
        'hmtx' => otHmtx($advances),
        'cmap' => $cmap,
        'glyf' => $gl['glyf'],
        'loca' => $gl['loca'],
    ], $more));
}

/**
 * Glyphs of the marks font: 0 .notdef 500, 1 'A' 600, 2 space 250, 3 U+0301 100, 4 'B' 500, 5 'C' 500, 6 'D' 500,
 * 7 'f' 300, 8 'i' 200, 9 the ligature 'fi' 500, 10 U+0300 100.
 *
 * @param array<string, string> $more
 */
function shpMarksFont(array $more = [], bool $space = true, ?string $cmap = null): string
{
    $cmap ??= otCmap4(array_merge($space ? [[0x20, 0x20, 2]] : [], [
        [ord('A'), ord('A'), 1], [ord('B'), ord('D'), 4], [ord('f'), ord('f'), 7], [ord('i'), ord('i'), 8],
        [0x0300, 0x0300, 10], [0x0301, 0x0301, 3],
    ]));

    return shpFont([500, 600, 250, 100, 500, 500, 500, 300, 200, 500, 100], $cmap, $more);
}

/**
 * The run a driver shapes of the whole text.
 *
 * @param array<string, float> $variations
 * @return array{glyphs: list<int>, clusters: list<int>, xAdvances: list<int>, yAdvances: list<int>, xOffsets: list<int>, yOffsets: list<int>}
 */
function shpShape(string $driver, string $font, string $text, bool $rtl = false, ?string $script = null, string $language = '', float $size = 1000.0, array $variations = []): array
{
    $direction = $rtl ? TextDirection::RIGHT_TO_LEFT : TextDirection::LEFT_TO_RIGHT;

    return unpackRun(makeShaper($driver)->shape($text, 0, strlen($text), new FontSource($font, 0, $variations), $size, $direction, $script, $language));
}

/** Values of whole font units at size 1000 of an em of 1000: v * 65536 each. */
function shpUnits(int ...$values): array
{
    return array_map(static fn (int $v): int => $v * 65536, $values);
}

/** A Single Substitution (GSUB type 1, format 2) of glyph $glyph to $to. */
function shpSingle(int $glyph, int $to): string
{
    return otU16(2).otU16(8).otU16(1).otU16($to).otCoverage([$glyph]);
}

/** A Multiple Substitution (GSUB type 2, format 1) of glyph $glyph into $into. */
function shpMultiple(int $glyph, array $into): string
{
    $cov = otCoverage([$glyph]);

    return otU16(1).otU16(8).otU16(1).otU16(8 + strlen($cov)).$cov
        .otU16(count($into)).implode('', array_map(otU16(...), $into));
}

/**
 * A context rule of format 3 (GSUB type 5, GPOS type 7): each input glyph its own one-glyph coverage, and the
 * records, [index, lookup] each.
 *
 * @param list<int> $inputs
 * @param list<array{int, int}> $records
 */
function shpContext(array $inputs, array $records): string
{
    $head = 6 + count($inputs) * 2 + count($records) * 4;
    $offsets = '';
    foreach (array_keys($inputs) as $k) {
        $offsets .= otU16($head + $k * 6);
    }
    $recs = '';
    foreach ($records as [$index, $lookup]) {
        $recs .= otU16($index).otU16($lookup);
    }

    return otU16(3).otU16(count($inputs)).otU16(count($records)).$offsets.$recs
        .implode('', array_map(static fn (int $g): string => otCoverage([$g]), $inputs));
}

/** An Extension subtable (format 1) wrapping a subtable of $type. */
function shpExtension(int $type, string $inner): string
{
    return otU16(1).otU16($type).otU32(8).$inner;
}

/** A Reverse Chaining Single Substitution (GSUB type 8) of $glyph to $to, followed by one of $lookahead glyphs. */
function shpReverse(int $glyph, int $to, array $lookahead = []): string
{
    if ($lookahead === []) {
        return otU16(1).otU16(12).otU16(0).otU16(0).otU16(1).otU16($to).otCoverage([$glyph]);
    }
    $cov = otCoverage([$glyph]);

    return otU16(1).otU16(14).otU16(0).otU16(1).otU16(14 + strlen($cov)).otU16(1).otU16($to).$cov.otCoverage($lookahead);
}

/** A Single Positioning (GPOS type 1, format 1) adding $xAdvance to glyph $glyph's advance. */
function shpAdvance(int $glyph, int $xAdvance): string
{
    return otU16(1).otU16(8).otU16(0x0004).otU16($xAdvance).otCoverage([$glyph]);
}

/** A mark-to-base subtable (GPOS type 4) of one mark and one base, each with one anchor of class 0. */
function shpMarkToBase(int $mark, array $markAnchor, int $base, array $baseAnchor): string
{
    $markCov = otCoverage([$mark]);
    $baseCov = otCoverage([$base]);
    $markArray = otU16(1).otU16(0).otU16(6).otU16(1).otU16($markAnchor[0]).otU16($markAnchor[1]);
    $baseArray = otU16(1).otU16(4).otU16(1).otU16($baseAnchor[0]).otU16($baseAnchor[1]);
    $a = 12;
    $b = $a + strlen($markCov);
    $c = $b + strlen($baseCov);
    $d = $c + strlen($markArray);

    return otU16(1).otU16($a).otU16($b).otU16(1).otU16($c).otU16($d).$markCov.$baseCov.$markArray.$baseArray;
}

/** A mark-to-mark subtable (GPOS type 6): U+0300 (10) on U+0301 (3), at (50, 200) over its own (50, 100). */
function shpMarkToMark(): string
{
    $m1 = otCoverage([10]);
    $m2 = otCoverage([3]);

    return otU16(1).otU16(12).otU16(12 + strlen($m1)).otU16(1).otU16(12 + strlen($m1) + strlen($m2))
        .otU16(12 + strlen($m1) + strlen($m2) + 12).$m1.$m2
        .otU16(1).otU16(0).otU16(6).otU16(1).otU16(50).otU16(100)
        .otU16(1).otU16(4).otU16(1).otU16(50).otU16(200);
}

/** A GSUB lookup (type 4) making 'f' (7) 'i' (8) the ligature 9, ignoring marks. */
function shpFiLigature(int $flag = 0x0008): array
{
    return ['type' => 4, 'flag' => $flag, 'subtables' => [otU16(1).otU16(8).otU16(1).otU16(14).otCoverage([7]).otU16(1).otU16(4).otU16(9).otU16(2).otU16(8)]];
}

/**
 * A GSUB or GPOS table of several scripts and optional FeatureVariations bytes (version 1.1 when given). Each script
 * has its tag, its default LangSys's features (or none) and LangSys of its languages.
 *
 * @param list<array{0: string, 1: ?list<int>, 2?: array<string, list<int>>}> $scripts
 * @param list<array{string, list<int>}> $features each feature's tag and its lookups' indices
 * @param list<array{type: int, flag?: int, subtables: list<string>}> $lookups
 */
function shpLayout(array $scripts, array $features, array $lookups, string $variations = ''): string
{
    $langSys = static fn (array $indices): string => otU16(0).otU16(0xFFFF).otU16(count($indices)).implode('', array_map(otU16(...), $indices));
    $records = '';
    $bodies = '';
    $at = 2 + count($scripts) * 6;
    foreach ($scripts as $script) {
        [$tag, $default] = $script;
        $languages = $script[2] ?? [];
        $head = 4 + count($languages) * 6;
        $langBodies = is_null($default) ? '' : $langSys($default);
        $langRecords = '';
        foreach ($languages as $lang => $indices) {
            $langRecords .= $lang.otU16($head + strlen($langBodies));
            $langBodies .= $langSys($indices);
        }
        $records .= $tag.otU16($at + strlen($bodies));
        $bodies .= otU16(is_null($default) ? 0 : $head).otU16(count($languages)).$langRecords.$langBodies;
    }
    $scriptList = otU16(count($scripts)).$records.$bodies;
    $records = '';
    $bodies = '';
    $at = 2 + count($features) * 6;
    foreach ($features as [$tag, $indices]) {
        $records .= $tag.otU16($at + strlen($bodies));
        $bodies .= otU16(0).otU16(count($indices)).implode('', array_map(otU16(...), $indices));
    }
    $featureList = otU16(count($features)).$records.$bodies;
    $alone = otLayoutTable([], $lookups);
    $lookupList = substr($alone, unpack('n', substr($alone, 8, 2))[1]);
    $head = $variations === '' ? 10 : 14;
    $featureAt = $head + strlen($scriptList);
    $lookupAt = $featureAt + strlen($featureList);

    return otU16(1).otU16($variations === '' ? 0 : 1).otU16($head).otU16($featureAt).otU16($lookupAt)
        .($variations === '' ? '' : otU32($lookupAt + strlen($lookupList))).$scriptList.$featureList.$lookupList.$variations;
}

/** A shaper's refusal of a call, as the message it throws. */
function shpRefusal(callable $call): string
{
    try {
        $call();
    } catch (TypographyException $refusal) {
        return $refusal->getMessage();
    }

    return '';
}

/** A font of three glyphs, 'A' 1 and 'B' 2, with the GSUB lookups given under 'ccmp'. */
function shpGsubFont(array $lookups, array $ccmp): string
{
    return shpFile(shpFont([500, 600, 700], otCmap4([[ord('A'), ord('B'), 1]]), ['GSUB' => otLayoutTable(['ccmp' => $ccmp], $lookups)]));
}

describe('the c and php shapers, step for step', function (): void {
    afterEach(function (): void {
        foreach ($GLOBALS['shpFiles'] as $path) {
            @unlink($path);
        }
        $GLOBALS['shpFiles'] = [];
    });

    it('holds a font to 64 glyphs and 64 nested lookups a character, at least 16384, and nesting to 64 deep', function (string $driver): void {
        // A context rule over 'A' calling itself twice makes two calls of each call: past 16384, GSUB and GPOS alike.
        $calls = shpGsubFont([['type' => 5, 'subtables' => [shpContext([1], [[0, 0], [0, 0]])]]], [0]);
        $gposCalls = shpFile(shpFont([500, 600, 700], otCmap4([[ord('A'), ord('A'), 1]]), [
            'GPOS' => otLayoutTable(['kern' => [0]], [['type' => 7, 'subtables' => [shpContext([1], [[0, 0], [0, 0]])]]]),
        ]));
        // Each Multiple Substitution makes 64 of glyph 1: 1, then 64 and 4096, then past 16384.
        $sixtyFour = ['type' => 2, 'subtables' => [shpMultiple(1, array_fill(0, 64, 1))]];
        $three = shpGsubFont([$sixtyFour, $sixtyFour, $sixtyFour], [0, 1, 2]);
        $two = shpGsubFont([$sixtyFour, $sixtyFour], [0, 1]);
        // Lookups 0 to k - 1 each a context rule over 'A' calling the next, lookup k a Single Substitution 1 -> 2:
        // lookup k is applied at depth k, so it applies for k 63 and not for k 64.
        $chain = static function (int $k): string {
            $lookups = [];
            for ($i = 0; $i < $k; $i++) {
                $lookups[] = ['type' => 5, 'subtables' => [shpContext([1], [[0, $i + 1]])]];
            }
            $lookups[] = ['type' => 1, 'subtables' => [shpSingle(1, 2)]];

            return shpGsubFont($lookups, [0]);
        };
        $deep = $chain(63);
        $past = $chain(64);
        $source = static fn (string $path): FontSource => new FontSource($path);
        $shaper = makeShaper($driver);
        $run = static fn (string $path) => $shaper->shape('A', 0, 1, $source($path), 1000.0, TextDirection::LEFT_TO_RIGHT, null, '');

        expect(shpRefusal(fn () => $run($calls)))
            ->toBe("Cannot shape {$source($calls)->key()}: The font's lookups apply lookups from other lookups more than 16384 times for 1 character.")
            ->and(shpRefusal(fn () => $run($gposCalls)))
            ->toBe("Cannot shape {$source($gposCalls)->key()}: The font's lookups apply lookups from other lookups more than 16384 times for 1 character.")
            ->and(shpRefusal(fn () => $run($three)))
            ->toBe("Cannot shape {$source($three)->key()}: The font's substitutions make more than 16384 glyphs of 1 character.")
            ->and($run($two)->count())->toBe(4096)
            ->and(unpackRun($run($deep))['glyphs'])->toBe([2])
            ->and(unpackRun($run($past))['glyphs'])->toBe([1]);
    })->with(['c', 'php']);

    it('refuses a value past 32 bits in font units, or once scaled', function (string $driver): void {
        // 'B' then 1099 'A': 1100 characters, 70400 nested lookups. GPOS lookup 0 calls lookup 2 six times at 'B',
        // lookup 2 calls lookup 1 11000 times, and lookup 1 adds 32767 to the advance: 66006 calls, and 'B' advances
        // 500 + 66000 * 32767 = 2,162,622,500 units, past 2^31 - 1 though at size 1/65536 (s = 1) it would scale to
        // 2,162,623. With four calls of lookup 2 it is 500 + 44000 * 32767 = 1,441,748,500, and (1,441,748,500 + 500)
        // / 1000 = 1,441,749. An advance of 65535 in an em of 16 is (65535 * 32767 * 65536 + 8) / 16, past 32 bits, at
        // size 32767; at size 8 it is 65535 * 32768 = 2,147,450,880.
        $gpos = static fn (int $calls): string => otLayoutTable(['kern' => [0]], [
            ['type' => 7, 'subtables' => [shpContext([2], array_fill(0, $calls, [0, 2]))]],
            ['type' => 1, 'subtables' => [shpAdvance(2, 32767)]],
            ['type' => 7, 'subtables' => [shpContext([2], array_fill(0, 11000, [0, 1]))]],
        ]);
        $cmap = otCmap4([[ord('A'), ord('B'), 1]]);
        $past = shpFile(shpFont([500, 600, 500], $cmap, ['GPOS' => $gpos(6)]));
        $within = shpFile(shpFont([500, 600, 500], $cmap, ['GPOS' => $gpos(4)]));
        $wide = shpFile(shpFont([500, 65535], $cmap, ['head' => otHead(16)]));
        $text = 'B'.str_repeat('A', 1099);
        $tiny = 1.0 / 65536.0;

        expect(shpRefusal(fn () => shpShape($driver, $past, $text, size: $tiny)))
            ->toBe("Cannot shape {$past}#0: At size 1.52588e-05 glyph 0 of the run is placed past what 32 bits of 1/65536 units hold.")
            ->and(shpShape($driver, $within, $text, size: $tiny)['xAdvances'][0])->toBe(1441749)
            ->and(shpRefusal(fn () => shpShape($driver, $wide, 'A', size: 32767.0)))
            ->toBe("Cannot shape {$wide}#0: At size 32767 glyph 0 of the run is placed past what 32 bits of 1/65536 units hold.")
            ->and(shpShape($driver, $wide, 'A', size: 8.0)['xAdvances'])->toBe([2147450880]);
    })->with(['c', 'php']);

    it('applies an Extension lookup as the type of its first subtable, and Reverse Chaining only on its own, last first', function (string $driver): void {
        // Subtable 0 wraps a Single Substitution of glyph 2, subtable 1 a Reverse Chaining one of glyph 1: the lookup
        // is type 1 and 'A' stays 1. Reverse Chaining 1 -> 2 where 2 follows, wrapped in an Extension: "AAB" is
        // 1 1 2, and last first the second 'A' becomes 2 and then the first: 2 2 2. A context rule calling it
        // applies nothing.
        $passedOver = shpGsubFont([['type' => 7, 'subtables' => [shpExtension(1, shpSingle(2, 0)), shpExtension(8, shpReverse(1, 2))]]], [0]);
        $reverse = shpGsubFont([['type' => 7, 'subtables' => [shpExtension(8, shpReverse(1, 2, [2]))]]], [0]);
        $alone = shpGsubFont([['type' => 8, 'subtables' => [shpReverse(1, 2)]]], [0]);
        $called = shpGsubFont([
            ['type' => 8, 'subtables' => [shpReverse(1, 2)]],
            ['type' => 5, 'subtables' => [shpContext([1], [[0, 0]])]],
        ], [1]);

        expect(shpShape($driver, $passedOver, 'A')['glyphs'])->toBe([1])
            ->and(shpShape($driver, $reverse, 'AAB')['glyphs'])->toBe([2, 2, 2])
            ->and(shpShape($driver, $alone, 'AA')['glyphs'])->toBe([2, 2])
            ->and(shpShape($driver, $called, 'A')['glyphs'])->toBe([1]);
    })->with(['c', 'php']);

    it('goes on after the input a context rule matched, and removes a glyph a Multiple Substitution makes nothing of', function (string $driver): void {
        // GSUB: a context rule over 'A' calls a Multiple Substitution of 1 into 1 1: each 'A' is matched once. A
        // Multiple Substitution of 1 into nothing takes 'A' out of "AB". GPOS: a context rule over two 'A' adds 100
        // to the first's advance and goes on after the second, so of "AAA" only the first gains.
        $context = shpGsubFont([
            ['type' => 5, 'subtables' => [shpContext([1], [[0, 1]])]],
            ['type' => 2, 'subtables' => [shpMultiple(1, [1, 1])]],
        ], [0]);
        $nothing = shpGsubFont([['type' => 2, 'subtables' => [shpMultiple(1, [])]]], [0]);
        $gpos = shpFile(shpFont([500, 600], otCmap4([[ord('A'), ord('A'), 1]]), ['GPOS' => otLayoutTable(['kern' => [0]], [
            ['type' => 7, 'subtables' => [shpContext([1, 1], [[0, 1]])]],
            ['type' => 1, 'subtables' => [shpAdvance(1, 100)]],
        ])]));
        $twice = shpShape($driver, $context, 'AA');
        $removed = shpShape($driver, $nothing, 'AB');

        expect(shpShape($driver, $context, 'A')['glyphs'])->toBe([1, 1])
            ->and([$twice['glyphs'], $twice['clusters']])->toBe([[1, 1, 1, 1], [0, 0, 1, 1]])
            ->and([$removed['glyphs'], $removed['clusters'], $removed['xAdvances']])->toBe([[2], [1], shpUnits(700)])
            ->and(shpShape($driver, $gpos, 'AAA')['xAdvances'])->toBe(shpUnits(700, 600, 600));
    })->with(['c', 'php']);

    it('takes classes from GDEF, else a nonspacing mark as a mark, and gives a substitution\'s glyph its class', function (string $driver): void {
        // U+0301 is Mn: a mark with no GDEF. Left to right with no GPOS its 100 advance first moves its offset back
        // 100; right to left it does not. A GDEF that calls glyph 3 a base keeps its advance. Where GDEF calls glyph 3
        // a mark, 'A' substituted by 3 is a mark: no advance, offset -100. With no GDEF the ligature 'fi' is a
        // ligature, which a lookup ignoring ligatures passes over.
        $plain = shpFile(shpMarksFont());
        $base = shpFile(shpMarksFont(['GDEF' => otU16(1).otU16(0).otU16(12).otU16(0).otU16(0).otU16(0).otU16(1).otU16(3).otU16(1).otU16(1)]));
        $mark = shpFile(shpMarksFont([
            'GDEF' => otU16(1).otU16(0).otU16(12).otU16(0).otU16(0).otU16(0).otU16(1).otU16(3).otU16(1).otU16(3),
            'GSUB' => otLayoutTable(['ccmp' => [0]], [['type' => 1, 'subtables' => [shpSingle(1, 3)]]]),
        ]));
        $ligature = static fn (int $flag): string => shpFile(shpMarksFont(['GSUB' => otLayoutTable(['liga' => [0, 1]], [
            shpFiLigature(0),
            ['type' => 1, 'flag' => $flag, 'subtables' => [shpSingle(9, 1)]],
        ])]));
        $ltr = shpShape($driver, $plain, "A\u{0301}");
        $rtl = shpShape($driver, $plain, "A\u{0301}", true);
        $substituted = shpShape($driver, $mark, 'A');

        expect([$ltr['xAdvances'], $ltr['xOffsets']])->toBe([shpUnits(600, 0), shpUnits(0, -100)])
            ->and([$rtl['glyphs'], $rtl['xAdvances'], $rtl['xOffsets']])->toBe([[3, 1], shpUnits(0, 600), [0, 0]])
            ->and(shpShape($driver, $base, "A\u{0301}")['xAdvances'])->toBe(shpUnits(600, 100))
            ->and([$substituted['glyphs'], $substituted['xAdvances'], $substituted['xOffsets']])->toBe([[3], [0], shpUnits(-100)])
            ->and(shpShape($driver, $ligature(0x0004), 'fi')['glyphs'])->toBe([9])
            ->and(shpShape($driver, $ligature(0), 'fi')['glyphs'])->toBe([1]);
    })->with(['c', 'php']);

    it('takes a variation sequence into its base, and shows a default-ignorable as the space glyph unless GSUB changed it', function (string $driver): void {
        // Format 14: 'A' U+FE0E is a default sequence, 'A' U+FE0F and U+FE0E U+FE0F glyph 4. "A" U+FE0E is 1, its
        // selector taken in; "A" U+FE0F is 4. In "A" U+FE0E U+FE0F the second selector is a glyph of its own, U+FE0F
        // having no glyph, default-ignorable: the space glyph, placed nowhere. A selector takes no selector in, so
        // U+FE0E U+FE0F is two space glyphs. With no format 14, "A" U+FE0F keeps its selector the
        // same way. ZWJ (U+200D) is the space glyph, or is taken out with no space; a GSUB that turns glyph 0 into 4
        // keeps it, with 4's advance.
        $uvs = otU32(1).substr(otU32(ord('A')), 1)."\0";
        $nonDefault = otU32(2).substr(otU32(ord('A')), 1).otU16(4).substr(otU32(0xFE0E), 1).otU16(4);
        $fmt14 = otU16(14).otU32(32 + strlen($uvs) + strlen($nonDefault)).otU32(2)
            .substr(otU32(0xFE0E), 1).otU32(32).otU32(0)
            .substr(otU32(0xFE0F), 1).otU32(0).otU32(32 + strlen($uvs))
            .$uvs.$nonDefault;
        $fmt4 = substr(otCmap4([[0x20, 0x20, 2], [ord('A'), ord('A'), 1], [ord('B'), ord('B'), 4]]), 12);
        $cmap = otU16(0).otU16(2).otU16(3).otU16(1).otU32(20).otU16(0).otU16(5).otU32(20 + strlen($fmt4)).$fmt4.$fmt14;
        $sequences = shpFile(shpMarksFont(cmap: $cmap));
        $plain = shpFile(shpMarksFont());
        $noSpace = shpFile(shpMarksFont(space: false));
        $changed = shpFile(shpMarksFont(['GSUB' => otLayoutTable(['ccmp' => [0]], [['type' => 1, 'subtables' => [shpSingle(0, 4)]]])]));
        $default = shpShape($driver, $sequences, "A\u{FE0E}");
        $both = shpShape($driver, $sequences, "A\u{FE0E}\u{FE0F}");
        $unknown = shpShape($driver, $plain, "A\u{FE0F}");
        $zwj = shpShape($driver, $plain, "A\u{200D}B");
        $gone = shpShape($driver, $noSpace, "A\u{200D}B");
        $kept = shpShape($driver, $changed, "A\u{200D}B");

        expect([$default['glyphs'], $default['clusters'], $default['xAdvances']])->toBe([[1], [0], shpUnits(600)])
            ->and(shpShape($driver, $sequences, "A\u{FE0F}")['glyphs'])->toBe([4])
            ->and([$both['glyphs'], $both['clusters'], $both['xAdvances']])->toBe([[1, 2], [0, 4], shpUnits(600, 0)])
            ->and(shpShape($driver, $sequences, "\u{FE0E}\u{FE0F}")['glyphs'])->toBe([2, 2])
            ->and([$unknown['glyphs'], $unknown['clusters'], $unknown['xAdvances']])->toBe([[1, 2], [0, 1], shpUnits(600, 0)])
            ->and([$zwj['glyphs'], $zwj['clusters'], $zwj['xAdvances']])->toBe([[1, 2, 4], [0, 1, 4], shpUnits(600, 0, 500)])
            ->and([$gone['glyphs'], $gone['clusters']])->toBe([[1, 4], [0, 4]])
            ->and([$kept['glyphs'], $kept['xAdvances']])->toBe([[1, 4, 4], shpUnits(600, 500, 500)]);
    })->with(['c', 'php']);

    it('applies rvrn alone first, then the default features with rtla right to left and never rtlm', function (string $driver): void {
        // Lookup 0 ('liga') is 4 -> 5, lookup 1 ('rvrn') 1 -> 4: rvrn first, 'A' becomes 4 and then 5.
        $order = shpFile(shpMarksFont(['GSUB' => shpLayout([['DFLT', [0, 1]]], [['liga', [0]], ['rvrn', [1]]], [
            ['type' => 1, 'subtables' => [shpSingle(4, 5)]],
            ['type' => 1, 'subtables' => [shpSingle(1, 4)]],
        ])]));
        $single = ['type' => 1, 'subtables' => [shpSingle(1, 4)]];
        $rtla = shpFile(shpMarksFont(['GSUB' => otLayoutTable(['rtla' => [0]], [$single])]));
        $rtlm = shpFile(shpMarksFont(['GSUB' => otLayoutTable(['rtlm' => [0]], [$single])]));
        $ltrm = shpFile(shpMarksFont(['GSUB' => otLayoutTable(['ltrm' => [0]], [$single])]));

        expect(shpShape($driver, $order, 'A')['glyphs'])->toBe([5])
            ->and(shpShape($driver, $rtla, 'A', true)['glyphs'])->toBe([4])
            ->and(shpShape($driver, $rtla, 'A')['glyphs'])->toBe([1])
            ->and(shpShape($driver, $rtlm, 'A', true)['glyphs'])->toBe([1])
            ->and(shpShape($driver, $ltrm, 'A')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $ltrm, 'A', true)['glyphs'])->toBe([1]);
    })->with(['c', 'php']);

    it('takes a feature\'s FeatureVariations alternate at the coordinates, an axis value past its end as the end', function (string $driver): void {
        // wght 100 to 900, default 400. 'liga' is lookup 0, 1 -> 4; where wght is 0.5 to 1.0 normalized, its
        // alternate is lookup 1, 1 -> 5. wght 900 and 2000 are 1.0: 5. wght 400 is 0 and 50 is -1.0: 4. A face with
        // no 'wdth' passes the coordinate over, and one with no axes passes them all over; one that is not finite is
        // refused before any driver sees it.
        $variations = otU16(1).otU16(0).otU32(1).otU32(16).otU32(30)
            .otU16(1).otU32(6).otU16(1).otU16(0).otF2Dot14(0.5).otF2Dot14(1.0)
            .otU16(1).otU16(0).otU16(1).otU16(0).otU32(12).otU16(0).otU16(1).otU16(1);
        $gsub = shpLayout([['DFLT', [0]]], [['liga', [0]]], [
            ['type' => 1, 'subtables' => [shpSingle(1, 4)]],
            ['type' => 1, 'subtables' => [shpSingle(1, 5)]],
        ], $variations);
        $font = shpFile(shpMarksFont(['GSUB' => $gsub, 'fvar' => otFvar([['wght', 100.0, 400.0, 900.0]])]));
        $plain = shpFile(shpMarksFont());

        expect(shpShape($driver, $font, 'A', variations: ['wght' => 900.0])['glyphs'])->toBe([5])
            ->and(shpShape($driver, $font, 'A', variations: ['wght' => 2000.0])['glyphs'])->toBe([5])
            ->and(shpShape($driver, $font, 'A', variations: ['wght' => 400.0])['glyphs'])->toBe([4])
            ->and(shpShape($driver, $font, 'A', variations: ['wght' => 50.0])['glyphs'])->toBe([4])
            ->and(shpShape($driver, $font, 'A', variations: ['wdth' => 50.0, 'wght' => 700.0])['glyphs'])->toBe([5])
            ->and(shpShape($driver, $plain, 'A', variations: ['wght' => 900.0])['glyphs'])->toBe([1])
            ->and(fn () => new FontSource($font, 0, ['wght' => NAN]))->toThrow(TypographyException::class);
    })->with(['c', 'php']);

    it('takes a script\'s OpenType tags, else DFLT, dflt or latn, and a language\'s tag from the c shaper\'s table', function (string $driver): void {
        // DFLT's 'liga' is 1 -> 4, latn's 1 -> 5; '1' and 'A' are both glyph 1. "1" is Common, shaped as DFLT; "A"
        // is Latin. Lao, N'Ko, Vai and Yi take tags that are not their codes in lower case. A table of only 'dflt',
        // or only 'latn', serves a script it lacks. 'si' is SNH and 'mk' MKD.
        $scripts = shpFile(shpFont([500, 600, 500, 500, 500, 500], otCmap4([[ord('1'), ord('1'), 1], [ord('A'), ord('A'), 1]]), [
            'GSUB' => shpLayout([['DFLT', [0]], ['latn', [1]]], [['liga', [0]], ['liga', [1]]], [
                ['type' => 1, 'subtables' => [shpSingle(1, 4)]],
                ['type' => 1, 'subtables' => [shpSingle(1, 5)]],
            ]),
        ]));
        $only = static fn (string $tag): string => shpFile(shpMarksFont([
            'GSUB' => otLayoutTable(['liga' => [0]], [['type' => 1, 'subtables' => [shpSingle(1, 4)]]], $tag),
        ]));
        $languages = shpFile(shpMarksFont(['GSUB' => shpLayout([['DFLT', [], ['MKD ' => [0], 'SNH ' => [0]]]], [['liga', [0]]], [
            ['type' => 1, 'subtables' => [shpSingle(1, 4)]],
        ])]));

        expect(shpShape($driver, $scripts, '1')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $scripts, 'A')['glyphs'])->toBe([5])
            ->and(shpShape($driver, $only('lao '), 'A', script: 'Laoo')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $only('nko '), 'A', script: 'Nkoo')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $only('vai '), 'A', script: 'Vaii')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $only('yi  '), 'A', script: 'Yiii')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $only('dflt'), 'A')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $only('latn'), 'A', script: 'Grek')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $only('grek'), 'A', script: 'Latn')['glyphs'])->toBe([1])
            ->and(shpShape($driver, $languages, 'A', language: 'si-LK')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $languages, 'A', language: 'mk')['glyphs'])->toBe([4])
            ->and(shpShape($driver, $languages, 'A', language: 'en')['glyphs'])->toBe([1]);
    })->with(['c', 'php']);

    it('uses kern only where GPOS has no kern feature, and reads a PairPos format 1 device table from its subtable', function (string $driver): void {
        // kern: ('A', 'B') -100. A GPOS 'kern' feature of no lookups still counts, so 'A' keeps 600. The variable
        // font's GDEF store adds 100 at wght 900 for the device table at byte 24 of the PairPos subtable, whose
        // PairSet is at byte 18: 'A' before 'B' advances 700 at wght 900 and 600 at 400.
        $kern = otU16(0).otU16(1).otU16(0).otU16(20).otU16(0x0001).otU16(1).otU16(6).otU16(0).otU16(0).otU16(1).otU16(4).otU16(-100);
        $noLookups = shpFile(shpMarksFont(['kern' => $kern, 'GPOS' => otLayoutTable(['kern' => []], [])]));
        $regionList = otU16(1).otU16(1).otU16(0).otU16(0x4000).otU16(0x4000);
        $store = otU16(1).otU32(12).otU16(1).otU32(12 + strlen($regionList)).$regionList.otU16(1).otU16(1).otU16(1).otU16(0).otU16(100);
        $gdef = otU16(1).otU16(3).otU16(0).otU16(0).otU16(0).otU16(0).otU16(0).otU32(18).$store;
        $pair = otU16(1).otU16(12).otU16(0x0040).otU16(0).otU16(1).otU16(18).otCoverage([1])
            .otU16(1).otU16(4).otU16(24).otU16(0).otU16(0).otU16(0x8000);
        $device = shpFile(shpMarksFont([
            'fvar' => otFvar([['wght', 400.0, 400.0, 900.0]]),
            'GDEF' => $gdef,
            'GPOS' => otLayoutTable(['kern' => [0]], [['type' => 2, 'subtables' => [$pair]]]),
        ]));

        expect(shpShape($driver, $noLookups, 'AB')['xAdvances'])->toBe(shpUnits(600, 500))
            ->and(shpShape($driver, $device, 'AB', variations: ['wght' => 900.0])['xAdvances'])->toBe(shpUnits(700, 500))
            ->and(shpShape($driver, $device, 'AB', variations: ['wght' => 400.0])['xAdvances'])->toBe(shpUnits(600, 500));
    })->with(['c', 'php']);

    it('joins cursive glyphs at their anchors, left to right and right to left', function (string $driver): void {
        // 'C' exits at (400, 100), 'D' enters at (50, 0). Left to right 'C' advances to its exit, 400; 'D' moves back
        // 50, its offset -50 and its advance 450. Right to left 'C' loses 400 of advance and offset, to 100 and -400,
        // and 'D' advances 50; drawn 'D' first. Either way 'D' hangs from 'C' with y offset 100 - 0.
        $cov = otCoverage([5, 6]);
        $cursive = otU16(1).otU16(14).otU16(2).otU16(0).otU16(22).otU16(28).otU16(0).$cov
            .otU16(1).otU16(400).otU16(100).otU16(1).otU16(50).otU16(0);
        $font = shpFile(shpMarksFont(['GPOS' => otLayoutTable(['curs' => [0]], [['type' => 3, 'subtables' => [$cursive]]])]));
        $ltr = shpShape($driver, $font, 'CD');
        $rtl = shpShape($driver, $font, 'CD', true);

        expect([$ltr['glyphs'], $ltr['xAdvances'], $ltr['xOffsets'], $ltr['yOffsets']])
            ->toBe([[5, 6], shpUnits(400, 450), shpUnits(0, -50), shpUnits(0, 100)])
            ->and([$rtl['glyphs'], $rtl['xAdvances'], $rtl['xOffsets'], $rtl['yOffsets']])
            ->toBe([[6, 5], shpUnits(50, 100), shpUnits(0, -400), shpUnits(100, 0)]);
    })->with(['c', 'php']);

    it('places a mark on the nearest base before it, from the advances on the side of its direction', function (string $driver): void {
        // Base 'A' anchor (300, 700), mark U+0301 anchor (50, 0): 250 across, 700 up from the base's origin. Left to
        // right the mark's origin is 600 on, so its offset is 250 - 600; right to left, drawn first, it is 250. U+0300
        // on 'A' after U+0301 finds 'A' past the mark: 250 - 600 - 0.
        $font = shpFile(shpMarksFont(['GPOS' => otLayoutTable(['mark' => [0]], [['type' => 4, 'subtables' => [shpMarkToBase(3, [50, 0], 1, [300, 700])]]])]));
        $past = shpFile(shpMarksFont(['GPOS' => otLayoutTable(['mark' => [0]], [['type' => 4, 'subtables' => [shpMarkToBase(10, [50, 0], 1, [300, 700])]]])]));
        $ltr = shpShape($driver, $font, "A\u{0301}");
        $rtl = shpShape($driver, $font, "A\u{0301}", true);
        $over = shpShape($driver, $past, "A\u{0301}\u{0300}");

        expect([$ltr['xOffsets'], $ltr['yOffsets']])->toBe([shpUnits(0, -350), shpUnits(0, 700)])
            ->and([$rtl['glyphs'], $rtl['xOffsets'], $rtl['yOffsets']])->toBe([[3, 1], shpUnits(250, 0), shpUnits(700, 0)])
            ->and([$over['glyphs'], $over['xAdvances'], $over['xOffsets'], $over['yOffsets']])
            ->toBe([[1, 3, 10], shpUnits(600, 0, 0), shpUnits(0, 0, -350), shpUnits(0, 0, 700)]);
    })->with(['c', 'php']);

    it('attaches a mark to a mark on the same base or component, and a mark to its ligature component, numbered from 1', function (string $driver): void {
        // U+0301 on 'A' at (300, 700) over (50, 0): -350, 700. U+0300 on U+0301 at (50, 200) over (50, 100) adds
        // U+0301's -350, 700 to 0, 100: -350, 800. In "f" U+0301 "i" U+0300 the U+0301 is inside the ligature 'fi',
        // after its component 1, and U+0300 after it is not: nothing attaches.
        $marks = shpFile(shpMarksFont([
            'GSUB' => otLayoutTable(['liga' => [0]], [shpFiLigature()]),
            'GPOS' => otLayoutTable(['mark' => [0], 'mkmk' => [1]], [
                ['type' => 4, 'subtables' => [shpMarkToBase(3, [50, 0], 1, [300, 700])]],
                ['type' => 6, 'subtables' => [shpMarkToMark()]],
            ]),
        ]));
        // Mark to ligature: 'fi' (9) has components at (100, 500) and (400, 600), U+0301 its anchor at (0, 0). Inside
        // the ligature after component 1 it takes the first, 100 - 500 = -400 across, and the ligature's cluster;
        // after the ligature it takes the last, 400 - 500 = -100.
        $ligArray = otU16(1).otU16(4).otU16(2).otU16(6).otU16(12).otU16(1).otU16(100).otU16(500).otU16(1).otU16(400).otU16(600);
        $markToLigature = otU16(1).otU16(12).otU16(18).otU16(1).otU16(24).otU16(36)
            .otCoverage([3]).otCoverage([9]).otU16(1).otU16(0).otU16(6).otU16(1).otU16(0).otU16(0).$ligArray;
        $ligature = shpFile(shpMarksFont([
            'GSUB' => otLayoutTable(['liga' => [0]], [shpFiLigature()]),
            'GPOS' => otLayoutTable(['mark' => [0]], [['type' => 5, 'subtables' => [$markToLigature]]]),
        ]));
        // A lookup of MarkAttachmentType 1, where U+0301 and U+0300 are of attachment class 1 and U+0302 (glyph 0)
        // of 2: U+0300 finds U+0301 past U+0302, which the flag skips, and goes 100 up.
        $attachClasses = otU16(1).otU16(0).otU16(11).otU16(2).otU16(0).otU16(0).otU16(1).str_repeat(otU16(0), 6).otU16(1);
        $filtered = shpFile(shpMarksFont([
            'GDEF' => otU16(1).otU16(0).otU16(0).otU16(0).otU16(0).otU16(12).$attachClasses,
            'GPOS' => otLayoutTable(['mkmk' => [0]], [['type' => 6, 'flag' => 0x0100, 'subtables' => [shpMarkToMark()]]]),
        ]));
        $skipped = shpShape($driver, $filtered, "A\u{0301}\u{0302}\u{0300}");
        $same = shpShape($driver, $marks, "A\u{0301}\u{0300}");
        $apart = shpShape($driver, $marks, "f\u{0301}i\u{0300}");
        $inside = shpShape($driver, $ligature, "f\u{0301}i");
        $after = shpShape($driver, $ligature, "fi\u{0301}");

        expect([$same['glyphs'], $same['xOffsets'], $same['yOffsets']])->toBe([[1, 3, 10], shpUnits(0, -350, -350), shpUnits(0, 700, 800)])
            ->and([$apart['glyphs'], $apart['xOffsets'], $apart['yOffsets']])->toBe([[9, 3, 10], [0, 0, 0], [0, 0, 0]])
            ->and([$skipped['glyphs'], $skipped['xOffsets'], $skipped['yOffsets']])->toBe([[1, 3, 0, 10], [0, 0, 0, 0], shpUnits(0, 0, 0, 100)])
            ->and([$inside['glyphs'], $inside['clusters'], $inside['xOffsets'], $inside['yOffsets']])
            ->toBe([[9, 3], [0, 0], shpUnits(0, -400), shpUnits(0, 500)])
            ->and([$after['glyphs'], $after['clusters'], $after['xOffsets'], $after['yOffsets']])
            ->toBe([[9, 3], [0, 2], shpUnits(0, -100), shpUnits(0, 600)]);
    })->with(['c', 'php']);

    it('kerns across marks from the kern table as the c shaper reads it', function (string $driver): void {
        // One subtable, its length 6 though it is 20: ('A', 'B') -100, kerned across U+0301. A plain subtable of
        // -100, a minimum one of -50 that is passed over, and a last override one with only ('A', 'C') 10: 'A' before
        // 'B' takes the override's 0, before 'C' its 10. Without the override, 'A' before 'B' is -100. Format 2:
        // 'A' is the row at byte 30 of the subtable, 'B' the column at 2: -70 at byte 32.
        $pairs = static fn (int $coverage, int $right, int $value): string => otU16(0).otU16(20).otU16($coverage)
            .otU16(1).otU16(6).otU16(0).otU16(0).otU16(1).otU16($right).otU16($value);
        $wrapped = otU16(0).otU16(1).otU16(0).otU16(6).otU16(0x0001).otU16(1).otU16(6).otU16(0).otU16(0).otU16(1).otU16(4).otU16(-100);
        $three = otU16(0).otU16(3).$pairs(0x0001, 4, -100).$pairs(0x0003, 4, -50).$pairs(0x0009, 5, 10);
        $two = otU16(0).otU16(2).$pairs(0x0001, 4, -100).$pairs(0x0003, 4, -50);
        $classes = otU16(0).otU16(1).otU16(0).otU16(34).otU16(0x0201)
            .otU16(4).otU16(14).otU16(20).otU16(26)
            .otU16(1).otU16(1).otU16(30)
            .otU16(4).otU16(1).otU16(2)
            .otU16(0).otU16(0).otU16(0).otU16(-70);
        $font = static fn (string $kern): string => shpFile(shpMarksFont(['kern' => $kern]));

        expect(shpShape($driver, $font($wrapped), "A\u{0301}B")['xAdvances'])->toBe(shpUnits(500, 0, 500))
            ->and(shpShape($driver, $font($three), 'AB')['xAdvances'])->toBe(shpUnits(600, 500))
            ->and(shpShape($driver, $font($three), 'AC')['xAdvances'])->toBe(shpUnits(610, 500))
            ->and(shpShape($driver, $font($two), 'AB')['xAdvances'])->toBe(shpUnits(500, 500))
            ->and(shpShape($driver, $font($classes), 'AB')['xAdvances'])->toBe(shpUnits(530, 500))
            ->and(shpShape($driver, $font($classes), 'AC')['xAdvances'])->toBe(shpUnits(600, 500));
    })->with(['c', 'php']);

    it('scales by the size times 65536 rounded half away from zero, each value rounded half away from zero', function (string $driver): void {
        // Size 1 + 0.5 / 65536: s = 65536.5 rounded, 65537. 'A' advances 500, (500 * 65537 + 500) / 1000 =
        // 32769, from 32768.5; U+0301, 500 too, is a mark that hangs back its 500 with no GPOS: -32769.
        $font = shpFile(shpFont([500, 500, 500], otCmap4([[ord('A'), ord('A'), 1], [0x0301, 0x0301, 2]])));
        $run = shpShape($driver, $font, "A\u{0301}", size: 1.0 + 0.5 / 65536.0);

        expect([$run['xAdvances'], $run['xOffsets']])->toBe([[32769, 0], [0, -32769]]);
    })->with(['c', 'php']);

    it('refuses a source it cannot open, naming the source', function (string $driver): void {
        $missing = new FontSource('/nonexistent/topside-font.ttf');
        $headless = new FontSource(shpFile(otSfnt(['maxp' => otMaxp(1), 'hhea' => otHhea(800, -200, 0, 1), 'hmtx' => otHmtx([500])])));
        $garbage = new FontSource(shpFile(str_repeat("\x7F", 64)));
        $shape = static fn (FontSource $source) => makeShaper($driver)->shape('A', 0, 1, $source, 10.0, TextDirection::LEFT_TO_RIGHT, null, '');

        expect(shpRefusal(fn () => $shape($missing)))->toBe("Cannot open {$missing->key()}: The file /nonexistent/topside-font.ttf could not be opened.")
            ->and(shpRefusal(fn () => $shape($headless)))->toBe("Cannot open {$headless->key()}: The face has no 'head' table.")
            ->and(shpRefusal(fn () => $shape($garbage)))->toStartWith("Cannot open {$garbage->key()}: ");
    })->with(['c', 'php']);
});
