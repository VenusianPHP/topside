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
