<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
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

/** The refusal's message when the driver named opens the source. */
function faceRefusal(string $driver, FontSource $source): string
{
    try {
        openFace($driver, $source);
    } catch (TypographyException $refusal) {
        return $refusal->getMessage();
    }

    return 'no refusal';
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

/**
 * The variable glyf fixture: 'wght' from 400 to 900, 400 the default; glyph 1 a 200 by 300 box from (0, 0) that gvar
 * moves by (+100, +50) at wght 900; MVAR's hasc +40 and hdsc -20 there. $avar is added when given, and $gvar replaces
 * the table when given.
 */
function faceVariableFont(?string $avar = null, ?string $gvar = null): string
{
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

    // MVAR: hasc (+40 at wght=1.0), hdsc (-20 at wght=1.0)
    // IVS at offset 12 + 2*8 = 28: format 1, regions at 12, 1 itemVarData at 22
    $regions = otU16(1).otU16(1).otF2Dot14(0.0).otF2Dot14(1.0).otF2Dot14(1.0);
    $varData = otU16(2).otU16(1).otU16(1).otU16(0).otU16(40).otU16(-20);
    $ivs = otU16(1).otU32(12).otU16(1).otU32(12 + strlen($regions)).$regions.$varData;
    $mvar = otU16(1).otU16(0).otU16(0).otU16(8).otU16(2).otU16(28)
        .'hasc'.otU16(0).otU16(0)
        .'hdsc'.otU16(0).otU16(1)
        .$ivs;

    return otWriteTempFont(otSfnt([
        'head' => otHead(1000, 0),
        'maxp' => otMaxp(2),
        'hhea' => otHhea(800, -200, 100),
        'fvar' => otFvar([['wght', 400.0, 400.0, 900.0]]),
        'gvar' => $gvar ?? $gvarHeader.$gvarOffsets.$glyph1Gvar,
        'MVAR' => $mvar,
        'glyf' => $gl['glyf'],
        'loca' => $gl['loca'],
    ] + (is_null($avar) ? [] : ['avar' => $avar])));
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

    it('opens a variable glyf face with fvar, avar, MVAR and gvar and matches c and php bit for bit', function (string $driver): void {
        $path = faceVariableFont();

        try {
            $source = new FontSource($path, 0, ['wght' => 650.0]);
            $face = openFace($driver, $source);
            // wght 650 is half way from 400 to 900: 0x8000. MVAR's hasc +40 and hdsc -20 at the peak are +20 and -10:
            // ascender 820, descender -210. gvar's (+100, +50) at the peak is (+50, +25) on each point of the
            // 200 by 300 box from (0, 0): (50, 25), (250, 25), (250, 325), (50, 325), times 64.
            expect($face->metrics(1000.0)->ascent)->toBe(820.0)
                ->and($face->metrics(1000.0)->descent)->toBe(210.0)
                ->and(readOutlineData($face->outline(1))['xy'])->toBe([
                    3200, 1600, 16000, 1600, 16000, 20800, 3200, 20800,
                ]);
            if ($driver === 'c') {
                $php = openFace('php', $source);
                expect($face->metrics(1000.0))->toEqual($php->metrics(1000.0))
                    ->and(readOutlineData($face->outline(1)))->toBe(readOutlineData($php->outline(1)));
            }
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('passes over an avar of another version, or with an axis whose pairs alone are longer than the table', function (string $driver): void {
        // Either way the face varies as with no avar: the box moved by (+50, +25). An avar whose pairs start in the
        // table and run past it is refused.
        $other = faceVariableFont(otU32(0x00030000).otU16(0).otU16(1).otU16(0));
        $long = faceVariableFont(otU32(0x00010000).otU16(0).otU16(1).otU16(4));
        $past = faceVariableFont(otU32(0x00010000).otU16(0).otU16(1).otU16(2));

        try {
            foreach ([$other, $long] as $path) {
                $face = openFace($driver, new FontSource($path, 0, ['wght' => 650.0]));
                expect(readOutlineData($face->outline(1))['xy'])->toBe([3200, 1600, 16000, 1600, 16000, 20800, 3200, 20800]);
            }
            expect(faceRefusal($driver, new FontSource($past, 0, ['wght' => 650.0])))
                ->toBe("Cannot open {$past}#0@wght=650: The 'avar' table's map for axis 0 lies past its bytes.");
        } finally {
            array_map(unlink(...), [$other, $long, $past]);
        }
    })->with(['c', 'php']);

    it('reads gvar only when coordinates are given, refusing then a header that does not hold', function (string $driver): void {
        $path = faceVariableFont(gvar: "\x00\x01");

        try {
            // With no coordinates the face opens and does not vary: the box from (0, 0) to (200, 300), times 64.
            $face = openFace($driver, new FontSource($path));
            expect(readOutlineData($face->outline(1))['xy'])->toBe([0, 0, 12800, 0, 12800, 19200, 0, 19200])
                ->and(faceRefusal($driver, new FontSource($path, 0, ['wght' => 650.0])))
                ->toBe("Cannot open {$path}#0@wght=650: The 'gvar' table is 2 bytes, short of its 20-byte header.");
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('opens a CFF2 face with a slanted FontMatrix and matches c and php bit for bit', function (string $driver): void {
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
        $sizing = $matrix.otCffInt(0)."\x11".otCffInt(0)."\x0C\x24";
        $csOff = $headerSize + strlen($sizing) + strlen($global);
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
            $face = openFace($driver, $source);
            // Divided through by yy, xy is 0.5: x' = x + y / 2. (0, 0), (100, 0), (100, 200) -> (200, 200), (0, 200)
            // -> (100, 200); the sub-font's offset of 0 shifted again is 0.
            expect(readOutlineData($face->outline(1))['xy'])->toBe([
                0, 0, 6400, 0, 12800, 12800, 6400, 12800,
            ]);
            if ($driver === 'c') {
                expect(readOutlineData($face->outline(1)))->toBe(readOutlineData(openFace('php', $source)->outline(1)));
            }
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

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

    it('refuses a collection of no faces, or of more faces than its bytes can hold', function (string $driver): void {
        $gl = otGlyfLoca(['']);
        $bytes = otCollection([['head' => otHead(1000), 'maxp' => otMaxp(1), 'hhea' => otHhea(800, -200, 0), 'glyf' => $gl['glyf'], 'loca' => $gl['loca']]]);
        $length = strlen($bytes);
        // One face for each 32 bytes at most: the count at byte 8 set to 0, and to one more than the bytes hold.
        $none = otWriteTempFont(substr_replace($bytes, otU32(0), 8, 4), 'ttc');
        $many = intdiv($length, 32) + 1;
        $over = otWriteTempFont(substr_replace($bytes, otU32($many), 8, 4), 'ttc');

        try {
            expect(faceRefusal($driver, new FontSource($none)))
                ->toBe("Cannot open {$none}#0: The collection says it has 0 faces, which its {$length} bytes cannot hold.")
                ->and(faceRefusal($driver, new FontSource($over)))
                ->toBe("Cannot open {$over}#0: The collection says it has {$many} faces, which its {$length} bytes cannot hold.");
        } finally {
            @unlink($none);
            @unlink($over);
        }
    })->with(['c', 'php']);

    it('works its metrics as a times the size, then over the units per em', function (string $driver): void {
        // 17 * 7 = 119 exactly, and 119 / 1000 is the double nearest 0.119; 17 * (7 / 1000) is the double after it.
        // -(-9) * 7 = 63, and 63 / 1000 is the double nearest 0.063.
        $gl = otGlyfLoca(['']);
        $path = otWriteTempFont(otSfnt(['head' => otHead(1000), 'maxp' => otMaxp(1), 'hhea' => otHhea(17, -9, 0), 'glyf' => $gl['glyf'], 'loca' => $gl['loca']]));

        try {
            $m = openFace($driver, new FontSource($path))->metrics(7.0);
            expect($m->ascent)->toBe(0.119)
                ->and($m->ascent)->not->toBe(17 * (7.0 / 1000))
                ->and($m->descent)->toBe(0.063)
                ->and($m->lineGap)->toBe(0.0);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('refuses invalid glyph, non-finite size, bitmap mask, and missing file, naming the source', function (string $driver): void {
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
            expect(fn () => $face->outline(1))->toThrow(TypographyException::class, "Cannot read {$path}#0: ")
                ->and(fn () => $face->outline(-1))->toThrow(TypographyException::class, "Cannot read {$path}#0: ")
                ->and(fn () => $face->metrics(NAN))->toThrow(TypographyException::class, "Cannot read {$path}#0: ")
                ->and(fn () => $face->metrics(INF))->toThrow(TypographyException::class, "Cannot read {$path}#0: ")
                ->and(fn () => $face->mask(0, 12.0))->toThrow(TypographyException::class, "The face {$path}#0 ")
                ->and(faceRefusal($driver, new FontSource($path.'.missing')))
                ->toBe("Cannot open {$path}.missing#0: The file {$path}.missing could not be opened.");
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('keeps a php face\'s outline in the typesetter, and the c typesetter reads a c face natively to the same mask', function (string $driver): void {
        $square = otBoxGlyph(100, 0, 900, 800);
        $gl = otGlyfLoca(['', $square]);
        $path = otWriteTempFont(otSfnt([
            'head' => otHead(1000),
            'maxp' => otMaxp(2),
            'hhea' => otHhea(800, -200, 0),
            'glyf' => $gl['glyf'],
            'loca' => $gl['loca'],
        ]));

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
        $maskBytes = static function (GlyphMask $mask): string {
            $ffi = FFI::cdef();
            $at = $ffi->new('uintptr_t');
            $at->cdata = $mask->address;

            return FFI::string($ffi->cast('uint8_t*', $at), $mask->height * $mask->stride);
        };

        try {
            $source = new FontSource($path);
            $pFace = openFace('php', $source);
            $pTs = typesetter('php');
            $pRun = $pTs->place($run, 0, 1, $pFace, 20.0, 0.0, 20.0);
            expect($pFace)->toBeInstanceOf(PHPFontFace::class)
                ->and($pTs->lacking($pRun, null))->toBe([1]);
            $pTs->keepOutline($pFace, 1, $pFace->outline(1));
            // The box from (100, 0) to (900, 800) at 20 over 1000 units is (2, 0) to (18, 16) pixels, the baseline at
            // y 20 and y down: ink from (2, 4) to (18, 20), each of its 16 by 16 pixels wholly covered.
            $pMask = $pTs->mask($pRun, 1.0, MaskDepth::ONE_BYTE);
            expect($pTs->ink($pRun))->toBe([2.0, 4.0, 18.0, 20.0])
                ->and([$pMask->width, $pMask->height, $pMask->stride, $pMask->left, $pMask->top])->toBe([16, 16, 16, 2, 4])
                ->and($maskBytes($pMask))->toBe(str_repeat("\xFF", 256));

            if ($driver === 'c') {
                $cFace = openFace('c', $source);
                $cTs = typesetter('c');
                expect($cFace)->toBeInstanceOf(CFontFace::class)
                    ->and($cTs)->toBeInstanceOf(CTypesetter::class);
                $cRun = $cTs->place($run, 0, 1, $cFace, 20.0, 0.0, 20.0);
                // Native keep: lacking() is empty without keepOutline().
                $cMask = $cTs->mask($cRun, 1.0, MaskDepth::ONE_BYTE);
                expect($cTs->lacking($cRun, null))->toBe([])
                    ->and($cTs->ink($cRun))->toBe($pTs->ink($pRun))
                    ->and([$cMask->width, $cMask->height, $cMask->stride, $cMask->left, $cMask->top])->toBe([16, 16, 16, 2, 4])
                    ->and($maskBytes($cMask))->toBe($maskBytes($pMask));
            }
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);
});
