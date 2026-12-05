<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\NutsAndBolts\ShapedMemory;
use Surface\Typography\Faces\CFontFace;
use Surface\Typography\Faces\PHPFontFace;
use Surface\Typography\Typesetters\CTypesetter;

function openFace(string $driver, FontSource $source): FontFace
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }

    return app('typography.faces')->driver($driver)->face($source);
}

/** Reads every coordinate, tag and contour end from an OutlineMemory into arrays for exact comparison. */
function readOutlineData(OutlineMemory $o): array
{
    $xy = [];
    $tags = [];
    $ends = [];
    for ($i = 0; $i < $o->points; $i++) {
        $xy[] = valueAt($o->xy + $i * $o->pointStep, 'int32_t');
        $xy[] = valueAt($o->xy + $i * $o->pointStep + $o->coordinateBytes, 'int32_t');
        $tags[] = valueAt($o->tags + $i, 'uint8_t') & $o->tagBits;
    }
    for ($i = 0; $i < $o->contours; $i++) {
        $ends[] = valueAt($o->ends + $i * $o->endBytes, 'uint16_t');
    }

    return [
        'points' => $o->points,
        'contours' => $o->contours,
        'unit' => $o->unit,
        'rule' => $o->rule,
        'xy' => $xy,
        'tags' => $tags,
        'ends' => $ends,
    ];
}

describe('the c and php face drivers', function (): void {
    it('opens a glyf face with simple and composite glyphs and matches bit for bit', function (string $driver): void {
        $square = otBoxGlyph(100, 0, 900, 800);
        $curve = otArchGlyph(200, 400, 400);
        // Composite glyph: places glyph 1 at (50, 25), then glyph 2 scaled by 0.5 at (100, 100)
        $comp = otU16(-1).str_repeat("\0", 8)
            .otU16(0x0022).otU16(1).chr(50).chr(25)
            .otU16(0x000A).otU16(2).chr(100).chr(100).otF2Dot14(0.5);
        $gl = otGlyfLoca(['', $square, $curve, $comp]);
        $path = otWriteTempFont(otSfnt([
            'head' => otHead(1000, 0),
            'maxp' => otMaxp(4),
            'hhea' => otHhea(800, -200, 100),
            'OS/2' => otOs2(400, 128, 750, -250, 50, 900, 300),
            'glyf' => $gl['glyf'],
            'loca' => $gl['loca'],
        ]));

        try {
            $source = new FontSource($path);
            $face = openFace($driver, $source);

            expect($face->source())->toEqual($source)
                ->and($face->unitsPerEm())->toBe(1000)
                ->and($face->glyphCount())->toBe(4)
                ->and($face->outlines())->toBeTrue()
                ->and($face->sizes())->toBe([]);

            // OS/2 fsSelection bit 7 (USE_TYPO_METRICS) selects typoAscender=750, typoDescender=-250, typoLineGap=50
            $m = $face->metrics(20.0);
            expect($m->ascent)->toBe(15.0)
                ->and($m->descent)->toBe(5.0)
                ->and($m->lineGap)->toBe(1.0);

            $empty = readOutlineData($face->outline(0));
            expect($empty['points'])->toBe(0)->and($empty['contours'])->toBe(0)->and($empty['unit'])->toBe(64000);

            $sq = readOutlineData($face->outline(1));
            expect($sq)->toBe([
                'points' => 4,
                'contours' => 1,
                'unit' => 64000,
                'rule' => FillRule::NON_ZERO,
                'xy' => [6400, 0, 57600, 0, 57600, 51200, 6400, 51200],
                'tags' => [1, 1, 1, 1],
                'ends' => [3],
            ]);

            $c = readOutlineData($face->outline(2));
            expect($c['tags'])->toBe([1, 0, 1])
                ->and($c['xy'])->toBe([0, 0, 12800, 25600, 25600, 0]);

            $cmp = readOutlineData($face->outline(3));
            expect($cmp['points'])->toBe(7)
                ->and($cmp['contours'])->toBe(2)
                ->and($cmp['ends'])->toBe([3, 6])
                ->and($cmp['xy'])->toBe([
                    9600, 1600, 60800, 1600, 60800, 52800, 9600, 52800,
                    6400, 6400, 12800, 19200, 19200, 6400,
                ]);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('opens a variable glyf face with fvar, avar, MVAR and gvar and matches c and php bit for bit', function (): void {
        if (! extension_loaded('letters')) {
            test()->markTestSkipped('The letters extension is not loaded.');
        }

        $square = otBoxGlyph(0, 0, 200, 300);
        $gl = otGlyfLoca(['', $square]);
        // gvar: 1 axis, 2 glyphs, glyph 1 shifts all 4 points by (+100, +50) at peak wght=+1.0
        $deltas = chr(3).chr(100).chr(100).chr(100).chr(100).chr(0x83)
            .chr(3).chr(50).chr(50).chr(50).chr(50).chr(0x83);
        $tuple = otU16(strlen($deltas)).otU16(0x8000).otF2Dot14(1.0);
        $glyph1Gvar = otU16(0x8001).otU16(4 + strlen($tuple)).$tuple."\x00".$deltas;
        if (strlen($glyph1Gvar) % 2) {
            $glyph1Gvar .= "\0";
        }
        $gvarHeader = otU16(1).otU16(0).otU16(1).otU16(0).otU32(0).otU16(2).otU16(0).otU32(20 + 6);
        $gvarOffsets = otU16(0).otU16(0).otU16(intdiv(strlen($glyph1Gvar), 2));
        $gvar = $gvarHeader.$gvarOffsets.$glyph1Gvar;

        // MVAR: hasc (+40 at wght=1.0), hdsc (-20 at wght=1.0)
        // IVS at offset 12 + 2*8 = 28: format 1, regions at 12, 1 itemVarData at 22
        $regions = otU16(1).otU16(1).otF2Dot14(0.0).otF2Dot14(1.0).otF2Dot14(1.0);
        $varData = otU16(2).otU16(1).otU16(1).otU16(0).otU16(40).otU16(-20);
        $ivs = otU16(1).otU32(12).otU16(1).otU32(12 + strlen($regions)).$regions.$varData;
        $mvar = otU16(1).otU16(0).otU16(0).otU16(8).otU16(2).otU16(28)
            .'hasc'.otU16(0).otU16(0)
            .'hdsc'.otU16(0).otU16(1)
            .$ivs;

        $path = otWriteTempFont(otSfnt([
            'head' => otHead(1000, 0),
            'maxp' => otMaxp(2),
            'hhea' => otHhea(800, -200, 100),
            'fvar' => otFvar([['wght', 400.0, 400.0, 900.0]]),
            'gvar' => $gvar,
            'MVAR' => $mvar,
            'glyf' => $gl['glyf'],
            'loca' => $gl['loca'],
        ]));

        try {
            $source = new FontSource($path, 0, ['wght' => 650.0]);
            $c = openFace('c', $source);
            $p = openFace('php', $source);

            expect($p->metrics(1000.0))->toEqual($c->metrics(1000.0))
                ->and($p->metrics(1000.0)->ascent)->toBe(820.0)
                ->and($p->metrics(1000.0)->descent)->toBe(210.0)
                ->and(readOutlineData($p->outline(1)))->toBe(readOutlineData($c->outline(1)))
                ->and(readOutlineData($p->outline(1))['xy'])->toBe([
                    3200, 1600, 16000, 1600, 16000, 20800, 3200, 20800,
                ]);
        } finally {
            @unlink($path);
        }
    });

    it('opens a CFF2 face with a slanted FontMatrix and matches c and php bit for bit', function (): void {
        if (! extension_loaded('letters')) {
            test()->markTestSkipped('The letters extension is not loaded.');
        }

        // Slanted CFF2 matrix: [0.001 0 0.0005 0.001 0 0]
        $matrix = otCffReal('0.001').otCffInt(0).otCffReal('0.0005').otCffReal('0.001').otCffInt(0).otCffInt(0)."\x0C\x07";
        $cs = otCffIndex([
            '',
            otCffInt(0).otCffInt(0)."\x15"
            .otCffInt(100)."\x06"
            ."\x1C".otU16(200)."\x07"
            .otCffInt(-100)."\x06",
        ], true);
        $global = otCffIndex([], true);
        $fdArray = otCffIndex([otCffInt(0).otCffInt(0)."\x12"], true);
        // Header (5 bytes) + Top DICT + Global Subr INDEX + CharStrings + FDArray
        $headerSize = 5;
        $placeholder = $matrix.otCffInt(0)."\x11".otCffInt(0)."\x0C\x24";
        $csOff = $headerSize + strlen($placeholder) + strlen($global);
        $fdOff = $csOff + strlen($cs);
        $topDict = $matrix.otCffInt($csOff)."\x11".otCffInt($fdOff)."\x0C\x24";
        $csOff = $headerSize + strlen($topDict) + strlen($global);
        $fdOff = $csOff + strlen($cs);
        $topDict = $matrix.otCffInt($csOff)."\x11".otCffInt($fdOff)."\x0C\x24";
        $cff2 = "\x02\x00\x05".otU16(strlen($topDict)).$topDict.$global.$cs.$fdArray;

        $path = otWriteTempFont(otSfnt([
            'head' => otHead(1000, 0),
            'maxp' => otMaxp(2),
            'hhea' => otHhea(800, -200, 0),
            'CFF2' => $cff2,
        ], 0x4F54544F), 'otf');

        try {
            $source = new FontSource($path);
            $c = openFace('c', $source);
            $p = openFace('php', $source);

            expect(readOutlineData($p->outline(1)))->toBe(readOutlineData($c->outline(1)))
                ->and(readOutlineData($p->outline(1))['xy'])->toBe([
                    0, 0, 6400, 0, 12800, 12800, 6400, 12800,
                ]);
        } finally {
            @unlink($path);
        }
    });

    it('opens faces inside a TrueType collection by index and caches per source', function (string $driver): void {
        $gl0 = otGlyfLoca(['']);
        $gl1 = otGlyfLoca(['', otBoxGlyph(0, 0, 500, 500)]);
        $path = otWriteTempFont(otCollection([
            ['head' => otHead(1000), 'maxp' => otMaxp(1), 'hhea' => otHhea(800, -200, 0), 'glyf' => $gl0['glyf'], 'loca' => $gl0['loca']],
            ['head' => otHead(2048), 'maxp' => otMaxp(2), 'hhea' => otHhea(1600, -448, 0), 'glyf' => $gl1['glyf'], 'loca' => $gl1['loca']],
        ]), 'ttc');

        try {
            $s0 = new FontSource($path, 0);
            $s1 = new FontSource($path, 1);
            $f0a = openFace($driver, $s0);
            $f0b = openFace($driver, $s0);
            $f1 = openFace($driver, $s1);

            expect($f0a)->toBe($f0b)
                ->and($f0a->unitsPerEm())->toBe(1000)
                ->and($f1->unitsPerEm())->toBe(2048)
                ->and($f1->glyphCount())->toBe(2);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('refuses invalid glyph, non-finite size, bitmap mask, and missing file', function (string $driver): void {
        $gl = otGlyfLoca(['']);
        $path = otWriteTempFont(otSfnt([
            'head' => otHead(1000),
            'maxp' => otMaxp(1),
            'hhea' => otHhea(800, -200, 0),
            'glyf' => $gl['glyf'],
            'loca' => $gl['loca'],
        ]));

        try {
            $face = openFace($driver, new FontSource($path));
            expect(fn () => $face->outline(1))->toThrow(TypographyException::class)
                ->and(fn () => $face->outline(-1))->toThrow(TypographyException::class)
                ->and(fn () => $face->metrics(NAN))->toThrow(TypographyException::class)
                ->and(fn () => $face->metrics(INF))->toThrow(TypographyException::class)
                ->and(fn () => $face->mask(0, 12.0))->toThrow(TypographyException::class)
                ->and(fn () => openFace($driver, new FontSource($path.'.missing')))->toThrow(TypographyException::class);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('gives CTypesetter a native face-backed keep for CFontFace so lacking() is empty and masks match php byte for byte', function (): void {
        if (! extension_loaded('letters')) {
            test()->markTestSkipped('The letters extension is not loaded.');
        }

        $square = otBoxGlyph(100, 0, 900, 800);
        $gl = otGlyfLoca(['', $square]);
        $path = otWriteTempFont(otSfnt([
            'head' => otHead(1000),
            'maxp' => otMaxp(2),
            'hhea' => otHhea(800, -200, 0),
            'glyf' => $gl['glyf'],
            'loca' => $gl['loca'],
        ]));

        try {
            $source = new FontSource($path);
            $cFace = openFace('c', $source);
            $pFace = openFace('php', $source);
            expect($cFace)->toBeInstanceOf(CFontFace::class)
                ->and($pFace)->toBeInstanceOf(PHPFontFace::class);

            $cTs = typesetter('c');
            $pTs = typesetter('php');
            expect($cTs)->toBeInstanceOf(CTypesetter::class);

            [$gMem, $gAddr] = heldBytes(pack('V', 1));
            [$cMem, $cAddr] = heldBytes(pack('V', 0));
            [$xaMem, $xaAddr] = heldBytes(pack('l', 1000));
            [$zMem, $zAddr] = heldBytes(pack('l', 0));
            $shaped = new ShapedMemory(1, $gAddr, 4, $cAddr, 4, $xaAddr, 4, $zAddr, 4, $zAddr, 4, $zAddr, 4, 1000, (object) [$gMem, $cMem, $xaMem, $zMem]);
            $run = new class($shaped) implements Surface\Contracts\Typography\ShapedRun
            {
                public function __construct(private ShapedMemory $m) {}

                public function count(): int
                {
                    return $this->m->count;
                }

                public function memory(): ShapedMemory
                {
                    return $this->m;
                }

                public function from(): int
                {
                    return 0;
                }

                public function to(): int
                {
                    return 1;
                }
            };

            $cRun = $cTs->place($run, 0, 1, $cFace, 20.0, 0.0, 20.0);
            // Native keep: lacking() must be empty without calling keepOutline()
            expect($cTs->lacking($cRun, null))->toBe([]);

            $pRun = $pTs->place($run, 0, 1, $pFace, 20.0, 0.0, 20.0);
            expect($pTs->lacking($pRun, null))->toBe([1]);
            $pTs->keepOutline($pFace, 1, $pFace->outline(1));

            expect($cTs->ink($cRun))->toEqual($pTs->ink($pRun));

            $cMask = $cTs->mask($cRun, 1.0, MaskDepth::ONE_BYTE);
            $pMask = $pTs->mask($pRun, 1.0, MaskDepth::ONE_BYTE);
            expect($cMask->width)->toBe($pMask->width)
                ->and($cMask->height)->toBe($pMask->height)
                ->and($cMask->stride)->toBe($pMask->stride)
                ->and($cMask->left)->toBe($pMask->left)
                ->and($cMask->top)->toBe($pMask->top);
            $ffi = FFI::cdef();
            $cPtr = $ffi->new('uint8_t*');
            $pPtr = $ffi->new('uint8_t*');
            $ffi->cast('uintptr_t*', FFI::addr($cPtr))[0] = $cMask->address;
            $ffi->cast('uintptr_t*', FFI::addr($pPtr))[0] = $pMask->address;
            expect(FFI::memcmp($cPtr, $pPtr, $cMask->height * $cMask->stride))->toBe(0);
        } finally {
            @unlink($path);
        }
    });
});
