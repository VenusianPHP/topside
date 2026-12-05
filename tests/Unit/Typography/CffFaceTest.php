<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\OutlineMemory;

/*
| 'CFF ' and 'CFF2' faces against both face drivers. Each expected number is worked by hand from the fixture's bytes;
| the c face's outline is also compared byte for byte with the php face's.
*/

/** The face the driver named opens for a file; the c driver's case is skipped when the letters extension is not loaded. */
function faceCffOpen(string $driver, string $path, array $variations = []): FontFace
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }

    return app('typography.faces')->driver($driver)->face(new FontSource($path, 0, $variations));
}

/**
 * An outline's points, tags and contour ends.
 *
 * @return array{xy: list<int>, tags: list<int>, ends: list<int>}
 */
function faceCffRead(OutlineMemory $o): array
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

    return ['xy' => $xy, 'tags' => $tags, 'ends' => $ends];
}

/**
 * Glyph $glyph's outline from the driver named; the c face's is checked byte for byte against the php face's.
 *
 * @return array{xy: list<int>, tags: list<int>, ends: list<int>}
 */
function faceCffOutline(string $driver, string $path, int $glyph, array $variations = []): array
{
    $outline = faceCffRead(faceCffOpen($driver, $path, $variations)->outline($glyph));
    if ($driver === 'c') {
        expect($outline)->toBe(faceCffRead(faceCffOpen('php', $path, $variations)->outline($glyph)));
    }

    return $outline;
}

/** The refusal's message when the driver named opens the file, or reads glyph $glyph of it. */
function faceCffRefusal(string $driver, string $path, ?int $glyph = null, array $variations = []): string
{
    try {
        $face = faceCffOpen($driver, $path, $variations);
        if (! is_null($glyph)) {
            $face->outline($glyph);
        }
    } catch (TypographyException $refusal) {
        return $refusal->getMessage();
    }

    return 'no refusal';
}

/** Type 2 charstring bytes: an int is pushed as 28 and 16 bits, a name is its operator, anything else is as written. */
function faceCffCs(int|string ...$tokens): string
{
    static $ops = [
        'rlineto' => "\x05", 'hlineto' => "\x06", 'callsubr' => "\x0a", 'endchar' => "\x0e", 'rmoveto' => "\x15",
        'random' => "\x0c\x17", 'mul' => "\x0c\x18",
    ];
    $bytes = '';
    foreach ($tokens as $token) {
        $bytes .= is_int($token) ? "\x1c".otU16($token) : ($ops[$token] ?? $token);
    }

    return $bytes;
}

/** A DICT integer in five bytes, so a DICT's length does not depend on the offsets it holds. */
function faceCffInt(int $v): string
{
    return "\x1d".otU32($v);
}

/** A FontMatrix entry of six real numbers. */
function faceCffMatrix(string ...$values): string
{
    return implode('', array_map(otCffReal(...), $values))."\x0c\x07";
}

/** A 300-unit square from (100, 100): a move, three lines, and the closing line endchar adds, which is dropped. */
function faceCffSquare(string $end = 'endchar'): string
{
    return faceCffCs(100, 100, 'rmoveto', 300, 0, 'rlineto', 0, 300, 'rlineto', -300, 0, 'rlineto', $end);
}

/** The square's 26.6 points with each coordinate a times x plus b times y plus c, in font units. */
function faceCffSquarePoints(callable $x, callable $y): array
{
    $xy = [];
    foreach ([[100, 100], [400, 100], [400, 400], [100, 400]] as [$px, $py]) {
        $xy[] = $x($px, $py) * 64;
        $xy[] = $y($px, $py) * 64;
    }

    return ['xy' => $xy, 'tags' => [1, 1, 1, 1], 'ends' => [3]];
}

/**
 * A 'CFF ' table. With $fds it is CID-keyed: ROS in the Top DICT, and each Font DICT's own entries, its Private DICT
 * (when the key is there, of its bytes) and that Private DICT's Subrs. $charset and $fdselect are raw bytes named by
 * the Top DICT.
 *
 * @param list<string> $charstrings
 * @param list<string> $subrs
 * @param list<string> $gsubrs
 * @param list<array{dict?: string, private?: string, subrs?: list<string>}>|null $fds
 */
function faceCffTable(
    array $charstrings,
    string $top = '',
    ?string $private = null,
    array $subrs = [],
    array $gsubrs = [],
    ?array $fds = null,
    ?string $fdselect = null,
    ?string $charset = null,
    string $header = "\x01\x00\x04\x04",
): string {
    $privateOf = static function (?string $bytes, array $subrs): array {
        if (is_null($bytes)) {
            return ['', ''];
        }

        return [$bytes.($subrs === [] ? '' : faceCffInt(strlen($bytes) + 6)."\x13"), $subrs === [] ? '' : otCffIndex($subrs)];
    };
    [$topPrivate, $topSubrs] = $privateOf($private, $subrs);
    $fdParts = array_map(static fn (array $fd): array => $privateOf($fd['private'] ?? null, $fd['subrs'] ?? []), $fds ?? []);
    $fontDicts = static function (int $at) use ($fds, $fdParts): string {
        $dicts = [];
        foreach ($fds ?? [] as $i => $fd) {
            [$bytes, $local] = $fdParts[$i];
            $dicts[] = ($fd['dict'] ?? '').(isset($fd['private']) ? faceCffInt(strlen($bytes)).faceCffInt($at)."\x12" : '');
            $at += strlen($bytes) + strlen($local);
        }

        return otCffIndex($dicts);
    };
    $dict = static fn (array $o): string => (is_null($fds) ? '' : faceCffInt(0).faceCffInt(0).faceCffInt(0)."\x0c\x1e")
        .$top.faceCffInt($o[0])."\x11"
        .(is_null($charset) ? '' : faceCffInt($o[2])."\x0f")
        .(is_null($private) ? '' : faceCffInt(strlen($topPrivate)).faceCffInt($o[1])."\x12")
        .(is_null($fdselect) ? '' : faceCffInt($o[3])."\x0c\x25")
        .(is_null($fds) ? '' : faceCffInt($o[4])."\x0c\x24");
    $head = $header.otCffIndex(['F']);
    $tail = otCffIndex([]).otCffIndex($gsubrs);
    $glyphs = otCffIndex($charstrings);
    $o = [strlen($head) + strlen(otCffIndex([$dict([0, 0, 0, 0, 0])])) + strlen($tail)];
    $o[1] = $o[0] + strlen($glyphs);
    $o[2] = $o[1] + strlen($topPrivate) + strlen($topSubrs);
    $o[3] = $o[2] + strlen($charset ?? '');
    $o[4] = $o[3] + strlen($fdselect ?? '');
    $fdArray = $fontDicts($o[4] + strlen($fontDicts(0)));

    return $head.otCffIndex([$dict($o)]).$tail.$glyphs.$topPrivate.$topSubrs.($charset ?? '').($fdselect ?? '')
        .$fdArray.implode('', array_map(static fn (array $part): string => $part[0].$part[1], $fdParts));
}

/**
 * A 'CFF2' table: its Font DICTs, raw FDSelect bytes, and a variation store whose stated length may be another
 * than its own.
 *
 * @param list<string> $charstrings
 * @param list<string> $fds
 */
function faceCff2Table(array $charstrings, string $top = '', array $fds = [''], ?string $fdselect = null, ?string $store = null, ?int $storeLength = null): string
{
    $glyphs = otCffIndex($charstrings, true);
    $fdarray = otCffIndex($fds, true);
    $global = otCffIndex([], true);
    $dict = static fn (array $o): string => $top.faceCffInt($o[0])."\x11".faceCffInt($o[2])."\x0c\x24"
        .(is_null($store) ? '' : faceCffInt($o[1])."\x18")
        .(is_null($fdselect) ? '' : faceCffInt($o[3])."\x0c\x25");
    $length = strlen($dict([0, 0, 0, 0]));
    $o = [5 + $length + strlen($global)];
    $o[1] = $o[0] + strlen($glyphs);
    $o[2] = $o[1] + (is_null($store) ? 0 : 2 + strlen($store));
    $o[3] = $o[2] + strlen($fdarray);

    return "\x02\x00\x05".otU16($length).$dict($o).$global.$glyphs
        .(is_null($store) ? '' : otU16($storeLength ?? strlen($store)).$store).$fdarray.($fdselect ?? '');
}

/** A font file of $glyphs glyphs whose outlines are the CFF table given, under head's $unitsPerEm. */
function faceCffFont(string $table, int $glyphs, int $unitsPerEm = 1000, array $more = [], string $tag = 'CFF '): string
{
    return otWriteTempFont(otSfnt(['head' => otHead($unitsPerEm), 'maxp' => otMaxp($glyphs), 'hhea' => otHhea(800, -200, 90), $tag => $table] + $more, 0x4F54544F), 'otf');
}

/** The random glyph: random times 1000 is the move's x, then a line right and a line up of 100 units. */
function faceCffRandomGlyph(): string
{
    return faceCffCs('random', 1000, 'mul', 0, 'rmoveto', 100, 0, 'rlineto', 0, 100, 'rlineto', 'endchar');
}

/**
 * The CID-keyed fixture. The Top DICT's matrix, five decimals each, is read as n times 10^-5 with nothing rounded:
 * xx = yy = 100, xy = 25, offsets 5050 and -2025, each 16.16, u = 100000. Font DICT 0 has no matrix and seed -5;
 * Font DICT 1 has the matrix 2 0 0 2 10 -0.25, read as xx = yy = 2 with u = 1, its y offset -0.25 brought to the
 * largest power, -16384, and Subrs of its own.
 * Glyph 1 is the square and glyph 2 the random glyph, both Font DICT 0's; glyph 3 the square through Font DICT 1's
 * local subroutine 0.
 */
function faceCffCidFont(string $fdselect): string
{
    $glyph3 = faceCffCs(100, 100, 'rmoveto', -107, 'callsubr', 0, 300, 'rlineto', -300, 0, 'rlineto', 'endchar');

    return faceCffFont(faceCffTable(
        [faceCffCs('endchar'), faceCffSquare(), faceCffRandomGlyph(), $glyph3],
        top: faceCffMatrix('0.00100', '0', '0.00025', '0.00100', '0.05050', '-0.02025'),
        fds: [
            ['private' => faceCffInt(-5)."\x0c\x13"],
            ['dict' => faceCffMatrix('2', '0', '0', '2', '10', '-0.25'), 'private' => '', 'subrs' => [faceCffCs(300, 0, 'rlineto', "\x0b")]],
        ],
        fdselect: $fdselect,
    ), 4);
}

describe('the c and php faces of CFF', function (): void {
    it('places a CID-keyed font through its matrices, FDSelect format 3 and format 0 alike', function (string $driver): void {
        // Format 3: glyphs 0 to 2 take Font DICT 0, glyph 3 Font DICT 1, the sentinel 4. Format 0: one byte a glyph.
        $three = faceCffCidFont("\x03".otU16(2).otU16(0)."\x00".otU16(3)."\x01".otU16(4));
        $zero = faceCffCidFont("\x00\x00\x00\x00\x01");

        try {
            foreach ([$three, $zero] as $path) {
                // Font DICT 0 takes the font's matrix alone, n = 100 * 65536. P = D(100 X + 25 Y, 100) = X + Y / 4,
                // Q = Y. Its offsets D(65536 * 5050, 100) = 50.5 units and -20.25 units are floored to 50 and -21,
                // and as a sub-font's that takes the font's, shifted down 16 bits again: 50 >> 16 = 0, -21 >> 16 =
                // -1. (100, 100) -> (125, 99); (400, 100) -> (425, 99); (400, 400) -> (500, 399); (100, 400) -> (200, 399).
                expect(faceCffOutline($driver, $path, 1))->toBe(faceCffSquarePoints(
                    static fn (int $x, int $y): int => $x + intdiv($y, 4),
                    static fn (int $x, int $y): int => $y - 1,
                ));
                // Font DICT 1's matrix under the font's: m = |0 * 0 + 100 * 2| = 200 (times 65536 twice), the divisor
                // 65536 * 1 * 100 (times 65536). P = D(100 * 2X + 25 * 2Y, 100) = 2X + Y / 2, Q = 2Y. Its x offset:
                // D(65536 (100 * 10 + 25 * -0.25), 200) = 4.96875 units, floored to 4, times 200 over 100: 8. Its y
                // offset: D(65536 (100 * -0.25), 200) = -0.125 units, floored to -1, times 2: -2.
                // (100, 100) -> (258, 198); (400, 100) -> (858, 198); (400, 400) -> (1008, 798); (100, 400) -> (408, 798).
                expect(faceCffOutline($driver, $path, 3))->toBe(faceCffSquarePoints(
                    static fn (int $x, int $y): int => 2 * $x + intdiv($y, 2) + 8,
                    static fn (int $x, int $y): int => 2 * $y - 2,
                ));
                // Seed -5 is negated to 5: random answers 6 as 16.16, times 1000 is 6000. The points (6000, 0),
                // (6559600, 0), (6559600, 6553600) through Font DICT 0's placing, (P + 512) >> 10 in 26.6:
                // x 6000 -> 6, 6559600 -> 6406, 6559600 + 6553600 / 4 = 8198000 -> 8006; y 0 - 65536 -> -64, and
                // 6553600 - 65536 -> 6336.
                expect(faceCffOutline($driver, $path, 2))->toBe(['xy' => [6, -64, 6406, -64, 8006, 6336], 'tags' => [1, 1, 1], 'ends' => [2]]);
            }
        } finally {
            @unlink($three);
            @unlink($zero);
        }
    })->with(['c', 'php']);

    it('finds a glyph\'s format 3 range from the first, stopping at a range that starts past the glyph', function (string $driver): void {
        // Ranges: from glyph 2 Font DICT 1, from glyph 0 Font DICT 1, the sentinel 3. Glyph 1 lies before the first
        // range's first, so it takes Font DICT 0, with no matrix; glyph 2 lies past the first range's end, 0, and
        // before the sentinel, so it takes the second range's Font DICT 1, whose 0.002 doubles it.
        $path = faceCffFont(faceCffTable(
            [faceCffCs('endchar'), faceCffSquare(), faceCffSquare()],
            fds: [[], ['dict' => faceCffMatrix('0.002', '0', '0', '0.002', '0', '0')]],
            fdselect: "\x03".otU16(2).otU16(2)."\x01".otU16(0)."\x01".otU16(3),
        ), 3);

        try {
            expect(faceCffOutline($driver, $path, 1))->toBe(faceCffSquarePoints(static fn (int $x): int => $x, static fn (int $x, int $y): int => $y))
                ->and(faceCffOutline($driver, $path, 2))->toBe(faceCffSquarePoints(static fn (int $x): int => 2 * $x, static fn (int $x, int $y): int => 2 * $y));
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('places a sub-font matrix alone, its offset floored in its own units before head resizes it', function (string $driver): void {
        // No Top DICT matrix. Font DICT 0's 0.002 is 2 at 10^-3 and its y offset -0.0005 is -5 at 10^-4, brought to
        // 10^-3: (-5 * 65536 - 5) / 10 = -32768. P = D(1000 * 2X, 1000) = 2X. The y offset D(65536 * -32768, 2 *
        // 65536) = -0.25 units, floored to -1, times 1000 * 2 over 1000: -2. (100, 100) -> (200, 198), and so on.
        $path = faceCffFont(faceCffTable(
            [faceCffCs('endchar'), faceCffSquare()],
            fds: [['dict' => faceCffMatrix('0.002', '0', '0', '0.002', '0', '-0.0005')]],
            fdselect: "\x00\x00\x00",
        ), 2);

        try {
            expect(faceCffOutline($driver, $path, 1))->toBe(faceCffSquarePoints(static fn (int $x): int => 2 * $x, static fn (int $x, int $y): int => 2 * $y - 2));
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('holds an outline to 32767 points and refuses one more, naming the source', function (string $driver): void {
        // A move to (0, 0), then lines of 1 unit alternately right and up, 48 to an hlineto. 32766 lines make 32767
        // points and the closing line's end a 32768th, which is the first point again and dropped. 32767 lines make
        // 32768 points, and the closing line's end would be a 32769th, past what the outline's 32767 and the one
        // the closing drops leave room for.
        $stairs = static function (int $lines): string {
            $bytes = faceCffCs(0, 0, 'rmoveto');
            for (; $lines > 0; $lines -= 48) {
                $bytes .= str_repeat(chr(140), min(48, $lines))."\x06";
            }

            return $bytes.faceCffCs('endchar');
        };
        $path = faceCffFont(faceCffTable([faceCffCs('endchar'), $stairs(32766), $stairs(32767)]), 3);

        try {
            $face = faceCffOpen($driver, $path);
            expect($face->outline(1)->points)->toBe(32767)
                ->and(faceCffRefusal($driver, $path, 2))->toBe("Cannot read {$path}#0: Glyph 2's charstring draws more than 32767 points.");
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('takes the end of a charstring as its endchar and the end of a subroutine as its return', function (string $driver): void {
        $path = faceCffFont(faceCffTable(
            [faceCffCs('endchar'), faceCffSquare(''), faceCffCs(100, 100, 'rmoveto', -107, 'callsubr', 0, 300, 'rlineto', -300, 0, 'rlineto', 'endchar')],
            private: '',
            subrs: [faceCffCs(300, 0, 'rlineto')],
        ), 3);
        $square = faceCffSquarePoints(static fn (int $x): int => $x, static fn (int $x, int $y): int => $y);

        try {
            expect(faceCffOutline($driver, $path, 1))->toBe($square)
                ->and(faceCffOutline($driver, $path, 2))->toBe($square);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('takes an initialRandomSeed given as a real number cut to its integer', function (string $driver): void {
        // 5.7 is 373555 as 16.16, shifted 16 right: 5. random answers 6, times 1000 is 6000: (6000 + 512) >> 10 = 6,
        // (6000 + 6553600 + 512) >> 10 = 6406.
        $path = faceCffFont(faceCffTable([faceCffCs('endchar'), faceCffRandomGlyph()], private: otCffReal('5.7')."\x0c\x13"), 2);

        try {
            expect(faceCffOutline($driver, $path, 1))->toBe(['xy' => [6, 0, 6406, 0, 6406, 6400], 'tags' => [1, 1, 1], 'ends' => [2]]);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('reads more than 256 Font DICTs as none, with no private dictionary and the Top DICT\'s matrix', function (string $driver): void {
        // Each Font DICT's Private DICT has seed -5 and a Subr, and so has a Private DICT the Top DICT names, which a
        // CID-keyed font does not read. With 256 Font DICTs, glyph 1 takes Font DICT 0's seed, 5, and the font's
        // matrix as a sub-font's, as in the CID-keyed case: x 6, 6406, 8006; y -64, -64, 6336.
        // With 257, the default seed 987654321: random answers 26802, times 1000 is 26802000. No sub-font: the
        // offsets are 50 and -21 units, not shifted again. x: 26802000 + 3276800 -> 29374; 33355600 + 3276800 ->
        // 35774; 33355600 + 1638400 + 3276800 -> 37374. y: -1376256 -> -1344; 6553600 - 1376256 -> 5056. Glyph 2's
        // call of local subroutine 0 finds no Subrs.
        $font = static fn (int $count): string => faceCffFont(faceCffTable(
            [faceCffCs('endchar'), faceCffRandomGlyph(), faceCffCs(0, 0, 'rmoveto', -107, 'callsubr', 0, 300, 'rlineto', 'endchar')],
            top: faceCffMatrix('0.00100', '0', '0.00025', '0.00100', '0.05050', '-0.02025'),
            private: faceCffInt(-5)."\x0c\x13",
            subrs: [faceCffCs(300, 0, 'rlineto', "\x0b")],
            fds: array_fill(0, $count, ['private' => faceCffInt(-5)."\x0c\x13", 'subrs' => [faceCffCs(300, 0, 'rlineto', "\x0b")]]),
            fdselect: "\x00\x00\x00\x00",
        ), 3);
        $all = $font(256);
        $none = $font(257);

        try {
            expect(faceCffOutline($driver, $all, 1))->toBe(['xy' => [6, -64, 6406, -64, 8006, 6336], 'tags' => [1, 1, 1], 'ends' => [2]])
                ->and(faceCffOutline($driver, $all, 2)['xy'])->toBe([0, -64, 19200, -64, 19200 + 4800, 19136])
                ->and(faceCffOutline($driver, $none, 1))->toBe(['xy' => [29374, -1344, 35774, -1344, 37374, 5056], 'tags' => [1, 1, 1], 'ends' => [2]])
                ->and(faceCffRefusal($driver, $none, 2))->toContain("Cannot read {$none}#0: ")
                ->and(faceCffRefusal($driver, $none, 2))->toContain('subroutine -107 of 0');
        } finally {
            @unlink($all);
            @unlink($none);
        }
    })->with(['c', 'php']);

    it('refuses a CFF table whose header, charset, FDSelect or Private DICT does not hold, naming the source', function (string $driver): void {
        $glyphs = [faceCffCs('endchar'), faceCffSquare(), faceCffSquare()];
        $refused = [
            // A CID-keyed font with no FDSelect, even with one Font DICT.
            faceCffFont(faceCffTable($glyphs, fds: [[]]), 3),
            // The header's offset size, 0 and 5.
            faceCffFont(faceCffTable($glyphs, header: "\x01\x00\x04\x00"), 3),
            faceCffFont(faceCffTable($glyphs, header: "\x01\x00\x04\x05"), 3),
            // The ISOAdobe charset holds 229 glyphs and Expert Subset 87.
            faceCffFont(faceCffTable(array_fill(0, 230, faceCffCs('endchar'))), 230),
            faceCffFont(faceCffTable(array_fill(0, 88, faceCffCs('endchar')), top: faceCffInt(2)."\x0f"), 88),
            // A format 1 range of 3 SIDs from glyph 1 runs past the 3 glyphs.
            faceCffFont(faceCffTable($glyphs, charset: "\x01".otU16(5)."\x02"), 3),
            // Subrs at 0.
            faceCffFont(faceCffTable($glyphs, private: faceCffInt(0)."\x13"), 3),
            // FDSelect format 3 with no ranges.
            faceCffFont(faceCffTable($glyphs, fds: [[]], fdselect: "\x03".otU16(0).otU16(3)), 3),
        ];
        $opened = [
            faceCffFont(faceCffTable($glyphs, header: "\x01\x00\x04\x01"), 3),
            faceCffFont(faceCffTable(array_fill(0, 87, faceCffCs('endchar')), top: faceCffInt(2)."\x0f"), 87),
            faceCffFont(faceCffTable($glyphs, charset: "\x01".otU16(5)."\x01"), 3),
        ];

        try {
            foreach ($refused as $path) {
                expect(faceCffRefusal($driver, $path))->toStartWith("Cannot open {$path}#0: The 'CFF ' table");
            }
            foreach ($opened as $path) {
                expect(faceCffOpen($driver, $path)->glyphCount())->toBeGreaterThan(2);
            }
        } finally {
            array_map(unlink(...), [...$refused, ...$opened]);
        }
    })->with(['c', 'php']);

    it('reads a CFF face\'s gvar when coordinates are given, refusing a header that does not hold', function (string $driver): void {
        $path = faceCffFont(faceCffTable([faceCffCs('endchar'), faceCffSquare()]), 2, more: [
            'fvar' => otFvar([['wght', 100.0, 400.0, 900.0]]),
            'gvar' => "\x00\x01",
        ]);

        try {
            expect(faceCffOutline($driver, $path, 1))->toBe(faceCffSquarePoints(static fn (int $x): int => $x, static fn (int $x, int $y): int => $y))
                ->and(faceCffRefusal($driver, $path, null, ['wght' => 900.0]))
                ->toBe("Cannot open {$path}#0@wght=900: The 'gvar' table is 2 bytes, short of its 20-byte header.");
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);
});

describe('the c and php faces of CFF2', function (): void {
    $square = faceCffSquare('');

    it('applies a CFF2 matrix that keeps the specification\'s rule and moves nothing', function (string $driver) use ($square): void {
        // 0.001 both ways under head's 1000, no slant, no offset: divided through by yy it is the identity, and the
        // sub-font's offset of 0 shifted again is 0.
        $path = faceCffFont(faceCff2Table([faceCffCs(), $square], top: faceCffMatrix('0.001', '0', '0', '0.001', '0', '0')), 2, tag: 'CFF2');

        try {
            expect(faceCffOutline($driver, $path, 1))->toBe(faceCffSquarePoints(static fn (int $x): int => $x, static fn (int $x, int $y): int => $y));
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);

    it('reads no FDSelect for one Font DICT and refuses FDSelect format 4 for two', function (string $driver) use ($square): void {
        $one = faceCffFont(faceCff2Table([faceCffCs(), $square], fdselect: "\x04"), 2, tag: 'CFF2');
        $two = faceCffFont(faceCff2Table([faceCffCs(), $square], fds: ['', ''], fdselect: "\x04".otU32(1).otU32(0)."\x00\x00".otU32(2)), 2, tag: 'CFF2');

        try {
            expect(faceCffOutline($driver, $one, 1))->toBe(faceCffSquarePoints(static fn (int $x): int => $x, static fn (int $x, int $y): int => $y))
                ->and(faceCffRefusal($driver, $two))->toBe("Cannot open {$two}#0: The 'CFF2' table's FDSelect has format 4; it reads 0 and 3.");
        } finally {
            @unlink($one);
            @unlink($two);
        }
    })->with(['c', 'php']);

    it('reads the variation store inside its stated length, on a face with no axes too', function (string $driver) use ($square): void {
        // Format 1, the region list at 12 (2 + 4 + 2 + 4), one data table at 16 of no items and no regions: 22 bytes.
        $store = static fn (int $axes): string => otU16(1).otU32(12).otU16(1).otU32(16).otU16($axes).otU16(0).otU16(0).otU16(0).otU16(0);
        $fits = faceCffFont(faceCff2Table([faceCffCs(), $square], store: $store(0)), 2, tag: 'CFF2');
        $short = faceCffFont(faceCff2Table([faceCffCs(), $square], store: $store(0), storeLength: 21), 2, tag: 'CFF2');
        $axes = faceCffFont(faceCff2Table([faceCffCs(), $square], store: $store(1)), 2, tag: 'CFF2');

        try {
            expect(faceCffOutline($driver, $fits, 1)['xy'])->toBe([6400, 6400, 25600, 6400, 25600, 25600, 6400, 25600])
                ->and(faceCffRefusal($driver, $short))->toBe("Cannot open {$short}#0: The 'CFF2' table's item variation data 0 lies past its bytes.")
                ->and(faceCffRefusal($driver, $axes))->toBe("Cannot open {$axes}#0: The 'CFF2' table's region list has 1 axes and 0 regions; the face has 0 axes, and the regions must fit.");
        } finally {
            array_map(unlink(...), [$fits, $short, $axes]);
        }
    })->with(['c', 'php']);

    it('reads no gvar for a CFF2 face, whatever its header', function (string $driver) use ($square): void {
        $path = faceCffFont(faceCff2Table([faceCffCs(), $square]), 2, more: [
            'fvar' => otFvar([['wght', 100.0, 400.0, 900.0]]),
            'gvar' => "\x00\x01",
        ], tag: 'CFF2');

        try {
            expect(faceCffOutline($driver, $path, 1, ['wght' => 900.0])['xy'])->toBe([6400, 6400, 25600, 6400, 25600, 25600, 6400, 25600]);
        } finally {
            @unlink($path);
        }
    })->with(['c', 'php']);
});
