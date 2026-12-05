<?php

declare(strict_types=1);

/*
| Byte-for-byte OpenType font table builders for topside's typography driver tests. Nothing reads a system font.
*/

function otU16(int $v): string
{
    return pack('n', $v & 0xFFFF);
}

function otU32(int $v): string
{
    return pack('N', $v & 0xFFFFFFFF);
}

function otFixed(float $v): string
{
    return otU32((int) round($v * 65536));
}

function otF2Dot14(float $v): string
{
    return otU16((int) round($v * 16384));
}

/** @param array<string, string> $tables */
function otSfnt(array $tables, int $version = 0x00010000, int $at = 0): string
{
    ksort($tables, SORT_STRING);
    $offset = $at + 12 + 16 * count($tables);
    $dir = otU32($version).otU16(count($tables)).otU16(0).otU16(0).otU16(0);
    $body = '';
    foreach ($tables as $tag => $bytes) {
        $dir .= str_pad($tag, 4).otU32(0).otU32($offset + strlen($body)).otU32(strlen($bytes));
        $body .= $bytes.str_repeat("\0", (4 - strlen($bytes) % 4) % 4);
    }

    return $dir.$body;
}

/** @param list<array<string, string>> $faces */
function otCollection(array $faces): string
{
    $header = 'ttcf'.otU32(0x00010000).otU32(count($faces));
    $offset = 12 + 4 * count($faces);
    $offsets = '';
    $body = '';
    foreach ($faces as $tables) {
        $offsets .= otU32($offset);
        $face = otSfnt($tables, isset($tables['CFF ']) || isset($tables['CFF2']) ? 0x4F54544F : 0x00010000, $offset);
        $body .= $face;
        $offset += strlen($face);
    }

    return $header.$offsets.$body;
}

function otHead(int $upem = 1000, int $locaForm = 0, int $macStyle = 0): string
{
    return str_repeat("\0", 18).otU16($upem).str_repeat("\0", 24).otU16($macStyle).str_repeat("\0", 4).otU16($locaForm).otU16(0);
}

function otMaxp(int $glyphs): string
{
    return otU32(0x00005000).otU16($glyphs);
}

function otHhea(int $asc = 800, int $desc = -200, int $gap = 100, int $hMetrics = 1): string
{
    return otU32(0x00010000).otU16($asc).otU16($desc).otU16($gap).str_repeat("\0", 24).otU16($hMetrics);
}

function otOs2(
    int $weight = 400,
    int $fsSelection = 0,
    int $typoAsc = 800,
    int $typoDesc = -200,
    int $typoGap = 100,
    int $winAsc = 800,
    int $winDesc = 200,
): string {
    return otU16(0).otU16(0).otU16($weight).str_repeat("\0", 56)
        .otU16($fsSelection).str_repeat("\0", 4)
        .otU16($typoAsc).otU16($typoDesc).otU16($typoGap).otU16($winAsc).otU16($winDesc);
}

/**
 * @param list<string> $glyphs
 * @return array{glyf: string, loca: string}
 */
function otGlyfLoca(array $glyphs): array
{
    $glyf = '';
    $loca = otU16(0);
    foreach ($glyphs as $g) {
        $glyf .= $g.(strlen($g) % 2 ? "\0" : '');
        $loca .= otU16(intdiv(strlen($glyf), 2));
    }

    return ['glyf' => $glyf, 'loca' => $loca];
}

/** A rectangular TrueType simple glyph from (x0, y0) to (x1, y1). */
function otBoxGlyph(int $x0, int $y0, int $x1, int $y1): string
{
    $w = $x1 - $x0;
    $h = $y1 - $y0;

    return otU16(1).str_repeat("\0", 8).otU16(3).otU16(0)
        ."\x01\x01\x01\x01"
        .otU16($x0).otU16($w).otU16(0).otU16(-$w)
        .otU16($y0).otU16(0).otU16($h).otU16(0);
}

/** A single quadratic arch TrueType glyph from (0, 0) through (cx, cy) off-curve to (ex, 0). */
function otArchGlyph(int $cx, int $cy, int $ex): string
{
    return otU16(1).str_repeat("\0", 8).otU16(2).otU16(0)
        ."\x01\x00\x01"
        .otU16(0).otU16($cx).otU16($ex - $cx)
        .otU16(0).otU16($cy).otU16(-$cy);
}

/** @param list<array{string, float, float, float}> $axes */
function otFvar(array $axes): string
{
    $body = '';
    foreach ($axes as [$tag, $min, $def, $max]) {
        $body .= str_pad($tag, 4).otFixed($min).otFixed($def).otFixed($max).otU16(0).otU16(256);
    }

    return otU16(1).otU16(0).otU16(16).otU16(2).otU16(count($axes)).otU16(20).otU16(0).otU16(4 + 4 * count($axes)).$body;
}

/** @param list<string> $items */
function otCffIndex(array $items, bool $cff2 = false): string
{
    if ($items === []) {
        return $cff2 ? otU32(0) : otU16(0);
    }
    $count = $cff2 ? otU32(count($items)) : otU16(count($items));
    $offset = 1;
    $offsets = otU32(1);
    $data = '';
    foreach ($items as $item) {
        $offset += strlen($item);
        $offsets .= otU32($offset);
        $data .= $item;
    }

    return $count."\x04".$offsets.$data;
}

function otCffInt(int $v): string
{
    if ($v >= -107 && $v <= 107) {
        return chr($v + 139);
    }

    return "\x1D".otU32($v);
}

function otCffReal(string $digits): string
{
    $map = ['0' => 0, '1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5, '6' => 6, '7' => 7, '8' => 8, '9' => 9, '.' => 0xA, 'E' => 0xB, 'e' => 0xC, '-' => 0xE];
    $nibs = [];
    for ($i = 0; $i < strlen($digits); $i++) {
        $nibs[] = $map[$digits[$i]];
    }
    $nibs[] = 0xF;
    if (count($nibs) % 2) {
        $nibs[] = 0xF;
    }
    $out = "\x1E";
    for ($i = 0; $i < count($nibs); $i += 2) {
        $out .= chr(($nibs[$i] << 4) | $nibs[$i + 1]);
    }

    return $out;
}

function otWriteTempFont(string $bytes, string $ext = 'ttf'): string
{
    $path = sys_get_temp_dir().'/topside-font-'.bin2hex(random_bytes(8)).'.'.$ext;
    file_put_contents($path, $bytes);

    return $path;
}

/** 'name' table holding UTF-16BE Windows English records (nameId => text). */
function otName(array $records): string
{
    $headerSize = 6 + count($records) * 12;
    $recs = '';
    $strings = '';
    foreach ($records as $id => $text) {
        $utf16 = mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');
        $recs .= otU16(3).otU16(1).otU16(0x0409).otU16($id).otU16(strlen($utf16)).otU16(strlen($strings));
        $strings .= $utf16;
    }

    return otU16(0).otU16(count($records)).otU16($headerSize).$recs.$strings;
}

/**
 * 'cmap' table with a Format 4 subtable (platform 3, encoding 1) from sorted [start, end, startGlyph] segments.
 *
 * @param list<array{int, int, int}> $segments
 */
function otCmap4(array $segments): string
{
    $segments[] = [0xFFFF, 0xFFFF, 0];
    $count = count($segments);
    $endCodes = '';
    $startCodes = '';
    $deltas = '';
    $ranges = '';
    foreach ($segments as [$start, $end, $gid]) {
        $endCodes .= otU16($end);
        $startCodes .= otU16($start);
        $delta = ($start === 0xFFFF && $end === 0xFFFF) ? 1 : (($gid - $start) & 0xFFFF);
        $deltas .= otU16($delta);
        $ranges .= otU16(0);
    }
    $sub = otU16(4).otU16(16 + $count * 8).otU16(0).otU16($count * 2).otU16(2).otU16(0).otU16(0)
        .$endCodes.otU16(0).$startCodes.$deltas.$ranges;

    return otU16(0).otU16(1).otU16(3).otU16(1).otU32(12).$sub;
}

/**
 * 'cmap' table with a Format 12 subtable (platform 3, encoding 10) from sorted [start, end, startGlyph] groups.
 *
 * @param list<array{int, int, int}> $groups
 */
function otCmap12(array $groups): string
{
    $body = '';
    foreach ($groups as [$start, $end, $gid]) {
        $body .= otU32($start).otU32($end).otU32($gid);
    }
    $sub = otU16(12).otU16(0).otU32(16 + strlen($body)).otU32(0).otU32(count($groups)).$body;

    return otU16(0).otU16(1).otU16(3).otU16(10).otU32(12).$sub;
}

/** Writes $bytes to a temporary font file with the given extension and returns its path. */
function otTempFile(string $bytes, string $ext = '.ttf'): string
{
    $path = sys_get_temp_dir().'/topside-ot-'.bin2hex(random_bytes(6)).$ext;
    file_put_contents($path, $bytes);

    return $path;
}

/** A glyph's small metrics, 5 bytes: height, width, bearing x, bearing y, advance. */
function otSmallMetrics(int $height, int $width, int $bearingX, int $bearingY, int $advance): string
{
    return pack('C2c2C', $height, $width, $bearingX, $bearingY, $advance);
}

/** A glyph's big metrics, 8 bytes: the small ones, then the vertical bearings and advance, here 0. */
function otBigMetrics(int $height, int $width, int $bearingX, int $bearingY, int $advance): string
{
    return otSmallMetrics($height, $width, $bearingX, $bearingY, $advance).pack('c2C', 0, 0, 0);
}

/**
 * One index subtable of a strike: glyphs $first to $last, its index format and the image format of its glyphs, and
 * each glyph's image record, metrics and all, by glyph number; a glyph left out has no image. Index formats 2 and 5
 * give every image's metrics in $metrics, big, and every image the same size.
 *
 * @param array<int, string> $images
 * @return array{first: int, last: int, index: int, image: int, images: array<int, string>, metrics: string}
 */
function otSbitSubtable(int $first, int $last, int $index, int $image, array $images, string $metrics = ''): array
{
    return ['first' => $first, 'last' => $last, 'index' => $index, 'image' => $image, 'images' => $images, 'metrics' => $metrics];
}

/**
 * A strike: its pixels per em both ways, its bit depth, its subtables, and its horizontal line: ascender, descender,
 * the most a glyph reaches above the baseline and the least below it, as 'EBLC' keeps them.
 *
 * @param list<array<string, mixed>> $subtables
 * @param array{int, int, int, int} $line
 * @return array{ppem: int, ppemX: int, depth: int, subtables: list<array<string, mixed>>, line: array{int, int, int, int}}
 */
function otSbitStrike(int $ppem, int $depth, array $subtables, array $line = [8, -2, 8, -2], ?int $ppemX = null): array
{
    return ['ppem' => $ppem, 'ppemX' => $ppemX ?? $ppem, 'depth' => $depth, 'subtables' => $subtables, 'line' => $line];
}

/**
 * 'EBLC' and 'EBDT' for strikes: the size records, then each strike's index subtable array and subtables; the images
 * in 'EBDT' in the order the subtables give them.
 *
 * @param list<array<string, mixed>> $strikes
 * @return array{EBLC: string, EBDT: string}
 */
function otSbitTables(array $strikes): array
{
    $ebdt = otU32(0x00020000);
    $arrays = [];
    foreach ($strikes as $strike) {
        $records = '';
        $tables = '';
        $count = count($strike['subtables']);
        foreach ($strike['subtables'] as $sub) {
            $records .= otU16($sub['first']).otU16($sub['last']).otU32(8 * $count + strlen($tables));
            $start = strlen($ebdt);
            $body = '';
            $range = range($sub['first'], $sub['last']);
            switch ($sub['index']) {
                case 1:
                case 3:
                    $offsets = [];
                    foreach ($range as $glyph) {
                        $offsets[] = strlen($body);
                        $body .= $sub['images'][$glyph] ?? '';
                    }
                    $offsets[] = strlen($body);
                    $table = $sub['index'] === 1 ? pack('N*', ...$offsets) : pack('n*', ...$offsets);
                    break;
                case 2:
                    foreach ($range as $glyph) {
                        $body .= $sub['images'][$glyph];
                    }
                    $table = otU32(strlen($sub['images'][$sub['first']])).$sub['metrics'];
                    break;
                case 4:
                    $table = otU32(count($sub['images']));
                    foreach ($sub['images'] as $glyph => $bytes) {
                        $table .= otU16($glyph).otU16(strlen($body));
                        $body .= $bytes;
                    }
                    $table .= otU16(0).otU16(strlen($body));
                    break;
                default:
                    $table = otU32(strlen((string) reset($sub['images']))).$sub['metrics'].otU32(count($sub['images']));
                    foreach ($sub['images'] as $glyph => $bytes) {
                        $table .= otU16($glyph);
                        $body .= $bytes;
                    }
                    break;
            }
            $table = otU16($sub['index']).otU16($sub['image']).otU32($start).$table;
            $tables .= str_pad($table, (strlen($table) + 3) & ~3, "\0");
            $ebdt .= $body;
        }
        $arrays[] = $records.$tables;
    }
    $eblc = otU32(0x00020000).otU32(count($strikes));
    $at = 8 + 48 * count($strikes);
    foreach ($strikes as $i => $strike) {
        [$ascender, $descender, $before, $after] = $strike['line'];
        $hori = pack('c2Cc7x2', $ascender, $descender, 0, 1, 0, 0, 0, 0, $before, $after);
        $eblc .= otU32($at).otU32(strlen($arrays[$i])).otU32(count($strike['subtables'])).otU32(0)
            .$hori.str_repeat("\0", 12).otU16(0).otU16(0xFFFF).pack('C3c', $strike['ppemX'], $strike['ppem'], $strike['depth'], 1);
        $at += strlen($arrays[$i]);
    }

    return ['EBLC' => $eblc.implode('', $arrays), 'EBDT' => $ebdt];
}

/**
 * A face of strikes alone: $glyphs glyphs, each with an advance of 500 in 'hmtx', and the strikes' tables.
 *
 * @param list<array<string, mixed>> $strikes
 * @param array<string, string> $more further tables, or ones in place of these
 */
function otSbitFont(int $glyphs, array $strikes, array $more = []): string
{
    return otSfnt($more + otSbitTables($strikes) + [
        'head' => otHead(1000),
        'maxp' => otMaxp($glyphs),
        'hhea' => otHhea(800, -200, 90, $glyphs),
        'hmtx' => str_repeat(otU16(500).otU16(0), $glyphs),
    ]);
}
