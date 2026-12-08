<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;
use Surface\Contracts\Typography\TypographyException;

/**
 * OpenType fvar, avar, MVAR and gvar readers and evaluators, matching ext-letters' integer arithmetic bit for bit.
 */
final class PHPVariation
{
    /**
     * Reads fvar axes.
     *
     * @return list<array{tag: int, minimum: int, def: int, maximum: int}>
     */
    public static function readFvar(PHPSfnt $sfnt): array
    {
        $t = $sfnt->table('fvar');
        if (is_null($t)) {
            return [];
        }
        $version = $t->u32(0);
        $offset = $t->u16(4);
        $pairs = $t->u16(6);
        $axes = $t->u16(8);
        $axisSize = $t->u16(10);
        $instances = $t->u16(12);
        $instanceSize = $t->u16(14);
        if (is_null($version) || is_null($offset) || is_null($pairs) || is_null($axes) || is_null($axisSize) || is_null($instances) || is_null($instanceSize)) {
            throw new TypographyException("The 'fvar' table is {$t->length} bytes, short of its 16-byte header.");
        }
        if ($version !== 0x00010000 || $axisSize !== 20 || $axes === 0
            || ! ($instanceSize === 4 + 4 * $axes || $instanceSize === 6 + 4 * $axes)
            || ! $t->fits($offset, $axisSize * $axes + $instanceSize * $instances)) {
            throw new TypographyException(sprintf(
                "The 'fvar' table, version 0x%08X with %d axes of %d bytes and %d instances of %d, does not hold what it says.",
                $version, $axes, $axisSize, $instances, $instanceSize,
            ));
        }
        $out = [];
        for ($i = 0; $i < $axes; $i++) {
            $at = $offset + $i * 20;
            $tag = $t->u32($at);
            $min = $t->i32($at + 4);
            $def = $t->i32($at + 8);
            $max = $t->i32($at + 12);
            if ($min > $def || $def > $max) {
                $min = $def;
                $max = $def;
            }
            $out[] = ['tag' => $tag, 'minimum' => $min, 'def' => $def, 'maximum' => $max];
        }

        return $out;
    }

    /**
     * Converts user variation coordinates (tag => float) to normalized 16.16 coordinates (or null if all zero).
     *
     * @param list<array{tag: int, minimum: int, def: int, maximum: int}> $axes
     * @param array<string, float> $variations
     * @param array{maps: list<PHPFontBytes>, store: ?PHPItemVariationStore, map: ?array<string, mixed>}|null $avar
     * @return list<int>|null
     */
    public static function normalize(array $axes, array $variations, ?array $avar): ?array
    {
        foreach ($variations as $tag => $value) {
            if (! is_finite($value)) {
                throw new TypographyException("The coordinate for '{$tag}' is not finite.");
            }
        }
        if ($axes === []) {
            return null;
        }
        $tagged = [];
        foreach ($variations as $tag => $value) {
            $tagged[PHPFontBytes::tag($tag)] = $value;
        }
        $normalized = [];
        foreach ($axes as $axis) {
            $design = $axis['def'];
            if (isset($tagged[$axis['tag']])) {
                $v = $tagged[$axis['tag']];
                if ($v * 65536.0 >= (float) $axis['maximum']) {
                    $design = $axis['maximum'];
                } elseif ($v * 65536.0 <= (float) $axis['minimum']) {
                    $design = $axis['minimum'];
                } else {
                    $f = (int) round($v * 65536.0);
                    $design = $f > $axis['maximum'] ? $axis['maximum'] : ($f < $axis['minimum'] ? $axis['minimum'] : $f);
                }
            }
            if ($design > $axis['def']) {
                $n = $design >= $axis['maximum'] ? 0x10000 : PHPFontBytes::divFix($design - $axis['def'], $axis['maximum'] - $axis['def']);
            } elseif ($design < $axis['def']) {
                $n = $design <= $axis['minimum'] ? -0x10000 : PHPFontBytes::divFix($design - $axis['def'], $axis['def'] - $axis['minimum']);
            } else {
                $n = 0;
            }
            $normalized[] = $n;
        }

        if (! is_null($avar)) {
            $axisCount = count($axes);
            for ($i = 0; $i < $axisCount; $i++) {
                $m = $avar['maps'][$i];
                $pairs = intdiv($m->length, 4);
                for ($j = 1; $j < $pairs; $j++) {
                    $from = $m->i16($j * 4) * 4;
                    $from0 = $m->i16(($j - 1) * 4) * 4;
                    $to = $m->i16($j * 4 + 2) * 4;
                    $to0 = $m->i16(($j - 1) * 4 + 2) * 4;
                    if ($normalized[$i] < $from) {
                        $normalized[$i] = PHPFontBytes::mulDiv($normalized[$i] - $from0, $to - $to0, $from - $from0) + $to0;
                        break;
                    }
                }
            }
            if (! is_null($avar['store'])) {
                $mapped = [];
                for ($i = 0; $i < $axisCount; $i++) {
                    [$outer, $inner] = is_null($avar['map']) ? [0, $i] : PHPItemVariationStore::mapEntry($avar['map'], $i);
                    $v = $normalized[$i] + $avar['store']->delta($outer, $inner, $normalized) * 4;
                    $mapped[] = $v >= 0x10000 ? 0x10000 : ($v <= -0x10000 ? -0x10000 : $v);
                }
                $normalized = $mapped;
            }
        }

        foreach ($normalized as $n) {
            if ($n !== 0) {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * Reads avar (version 1 or 2). One of another version or axis count, or with an axis whose pairs alone are
     * longer than the table, is passed over: the face has none.
     *
     * @return array{maps: list<PHPFontBytes>, store: ?PHPItemVariationStore, map: ?array<string, mixed>}|null
     */
    public static function readAvar(PHPSfnt $sfnt, int $axes): ?array
    {
        $t = $sfnt->table('avar');
        if (is_null($t)) {
            return null;
        }
        $version = $t->u32(0);
        $count = $t->u32(4);
        if (is_null($version) || is_null($count)) {
            throw new TypographyException("The 'avar' table is {$t->length} bytes, short of its 8-byte header.");
        }
        // A version other than 1 or 2, or an axis count other than the face's, and the table is passed over.
        if (($version !== 0x00010000 && $version !== 0x00020000) || $count !== $axes) {
            return null;
        }
        $at = 8;
        $maps = [];
        for ($i = 0; $i < $axes; $i++) {
            $pairs = $t->u16($at);
            // An axis whose pairs alone are longer than the table passes the table over; pairs that start in the
            // table and run past it are refused.
            if (! is_null($pairs) && $pairs * 4 > $t->length) {
                return null;
            }
            $sub = is_null($pairs) ? null : $t->sub($at + 2, $pairs * 4);
            if (is_null($sub)) {
                throw new TypographyException("The 'avar' table's map for axis {$i} lies past its bytes.");
            }
            $maps[] = $sub;
            $at += 2 + $pairs * 4;
        }
        $store = null;
        $map = null;
        if ($version === 0x00020000) {
            $mapOffset = $t->u32($at);
            $storeOffset = $t->u32($at + 4);
            if (is_null($mapOffset) || is_null($storeOffset)) {
                throw new TypographyException("The 'avar' table's version 2 offsets lie past its bytes.");
            }
            if ($storeOffset !== 0) {
                $store = PHPItemVariationStore::read($t, $storeOffset, $axes, 'avar');
            }
            if ($mapOffset !== 0) {
                if (is_null($store)) {
                    throw new TypographyException("The 'avar' table has an index map and no store for it.");
                }
                $map = $store->readMap($t, $mapOffset, 'avar');
            }
        }

        return ['maps' => $maps, 'store' => $store, 'map' => $map];
    }

    /**
     * Reads MVAR line-metric deltas (hasc, hdsc, hlgp).
     *
     * @return array{store: PHPItemVariationStore, has: array{bool, bool, bool}, outer: array{int, int, int}, inner: array{int, int, int}}|null
     */
    public static function readMvar(PHPSfnt $sfnt, int $axes): ?array
    {
        if ($axes === 0) {
            return null;
        }
        $t = $sfnt->table('MVAR');
        if (is_null($t)) {
            return null;
        }
        $major = $t->u16(0);
        $recordSize = $t->u16(6);
        $count = $t->u16(8);
        $storeOffset = $t->u16(10);
        if (is_null($major) || is_null($recordSize) || is_null($count) || is_null($storeOffset)) {
            throw new TypographyException("The 'MVAR' table is {$t->length} bytes, short of its 12-byte header.");
        }
        if ($major !== 1 || $recordSize < 8 || ! $t->fits(12, $count * $recordSize)) {
            throw new TypographyException("The 'MVAR' table, major version {$major} with {$count} records of {$recordSize} bytes, does not hold what it says.");
        }
        if ($count === 0) {
            return null;
        }
        if ($storeOffset === 0) {
            throw new TypographyException("The 'MVAR' table has {$count} records and no item variation store.");
        }
        $store = PHPItemVariationStore::read($t, $storeOffset, $axes, 'MVAR');
        $wanted = [PHPFontBytes::tag('hasc'), PHPFontBytes::tag('hdsc'), PHPFontBytes::tag('hlgp')];
        $has = [false, false, false];
        $outer = [0, 0, 0];
        $inner = [0, 0, 0];
        for ($i = 0; $i < $count; $i++) {
            $at = 12 + $i * $recordSize;
            $tag = $t->u32($at);
            $o = $t->u16($at + 4);
            $in = $t->u16($at + 6);
            if (! ($o === 0xFFFF && $in === 0xFFFF) && ($o >= count($store->data) || $in >= $store->data[$o]['items'])) {
                $name = PHPFontBytes::tagText($tag);
                throw new TypographyException("The 'MVAR' table's record for '{$name}' names item {$in} of data {$o}, which its store lacks.");
            }
            for ($k = 0; $k < 3; $k++) {
                if ($tag === $wanted[$k]) {
                    $has[$k] = true;
                    $outer[$k] = $o;
                    $inner[$k] = $in;
                }
            }
        }

        return ['store' => $store, 'has' => $has, 'outer' => $outer, 'inner' => $inner];
    }

    /**
     * @param array{store: PHPItemVariationStore, has: array{bool, bool, bool}, outer: array{int, int, int}, inner: array{int, int, int}}|null $mvar
     * @param list<int>|null $normalized
     * @return array{int, int, int}
     */
    public static function mvarLineDeltas(?array $mvar, ?array $normalized): array
    {
        if (is_null($mvar) || is_null($normalized)) {
            return [0, 0, 0];
        }
        $deltas = [0, 0, 0];
        for ($k = 0; $k < 3; $k++) {
            if ($mvar['has'][$k]) {
                $deltas[$k] = $mvar['store']->delta($mvar['outer'][$k], $mvar['inner'][$k], $normalized);
            }
        }

        return $deltas;
    }

    /**
     * Reads gvar header and validates glyph data offsets.
     *
     * @return array{table: PHPFontBytes, axes: int, sharedCount: int, shared: PHPFontBytes, glyphCount: int, longOffsets: bool, offsets: PHPFontBytes, dataAt: int}|null
     */
    public static function readGvar(PHPSfnt $sfnt, int $axes): ?array
    {
        if ($axes === 0) {
            return null;
        }
        $t = $sfnt->table('gvar');
        if (is_null($t)) {
            return null;
        }
        $version = $t->u32(0);
        $axisCount = $t->u16(4);
        $sharedCount = $t->u16(6);
        $sharedAt = $t->u32(8);
        $glyphCount = $t->u16(12);
        $flags = $t->u16(14);
        $dataAt = $t->u32(16);
        if (is_null($version) || is_null($axisCount) || is_null($sharedCount) || is_null($sharedAt) || is_null($glyphCount) || is_null($flags) || is_null($dataAt)) {
            throw new TypographyException("The 'gvar' table is {$t->length} bytes, short of its 20-byte header.");
        }
        if ($version !== 0x00010000 || $axisCount !== $axes) {
            throw new TypographyException(sprintf(
                "The 'gvar' table is version 0x%08X for %d axes; it reads version 1 for the face's %d.",
                $version, $axisCount, $axes,
            ));
        }
        $longOffsets = ($flags & 1) !== 0;
        $size = $longOffsets ? 4 : 2;
        $offsets = $t->sub(20, ($glyphCount + 1) * $size);
        $shared = $t->sub($sharedAt, $sharedCount * $axes * 2);
        if (is_null($offsets) || is_null($shared) || $dataAt > $t->length) {
            throw new TypographyException("The 'gvar' table's offsets for {$glyphCount} glyphs, or its {$sharedCount} shared tuples, lie past its {$t->length} bytes.");
        }
        $last = 0;
        for ($g = 0; $g <= $glyphCount; $g++) {
            $at = $offsets->uint($g * $size, $size);
            if (! $longOffsets) {
                $at *= 2;
            }
            if ($at < $last || $dataAt + $at > $t->length) {
                throw new TypographyException("The 'gvar' table's data offset for glyph {$g} goes back, or lies past its {$t->length} bytes.");
            }
            $last = $at;
        }

        return [
            'table' => $t,
            'axes' => $axes,
            'sharedCount' => $sharedCount,
            'shared' => $shared,
            'glyphCount' => $glyphCount,
            'longOffsets' => $longOffsets,
            'offsets' => $offsets,
            'dataAt' => $dataAt,
        ];
    }

    /**
     * Computes 16.16 point deltas (dx, dy) for a glyph from gvar.
     *
     * @param array{table: PHPFontBytes, axes: int, sharedCount: int, shared: PHPFontBytes, glyphCount: int, longOffsets: bool, offsets: PHPFontBytes, dataAt: int}|null $gvar
     * @param list<int> $normalized
     * @param CData $orig int64_t, each point's x then y
     * @param CData $ends int32_t, each contour's last point
     * @return array{CData, CData} dx and dy, int64_t, $count of each
     */
    public static function gvarDeltas(?array $gvar, int $glyph, array $normalized, int $count, CData $orig, CData $ends, int $contours): array
    {
        $dx = PHPMemory::owned('int64_t', $count);
        $dy = PHPMemory::owned('int64_t', $count);
        if (is_null($gvar) || $glyph >= $gvar['glyphCount']) {
            return [$dx, $dy];
        }
        $size = $gvar['longOffsets'] ? 4 : 2;
        $a = $gvar['offsets']->uint($glyph * $size, $size);
        $b = $gvar['offsets']->uint(($glyph + 1) * $size, $size);
        if (! $gvar['longOffsets']) {
            $a *= 2;
            $b *= 2;
        }
        $s = $gvar['table']->sub($gvar['dataAt'] + $a, $b - $a);
        if (is_null($s) || $s->length === 0) {
            return [$dx, $dy];
        }
        $tuples = $s->u16(0);
        $dataOffset = $s->u16(2);
        if (is_null($tuples) || is_null($dataOffset) || $dataOffset > $s->length) {
            throw new TypographyException("Glyph {$glyph}'s variation header lies past its {$s->length} bytes.");
        }
        $header = 4;
        $data = $dataOffset;
        $in = PHPMemory::owned('int64_t', $count * 2);
        for ($j = 0; $j < $count * 2; $j++) {
            $in[$j] = $orig[$j] * 65536;
        }
        $out = PHPMemory::owned('int64_t', $count * 2);
        $touched = PHPMemory::owned('uint8_t', $count);
        $sharedAll = false;
        $sharedPoints = null;
        $sharedCount = 0;
        if (($tuples & 0x8000) !== 0) {
            [$sharedAll, $sharedPoints, $sharedCount] = self::readPackedPoints($s, $data, $glyph);
        }
        $tupleCount = $tuples & 0x0FFF;
        $axes = $gvar['axes'];
        for ($t = 0; $t < $tupleCount; $t++) {
            $tupleSize = $s->u16($header);
            $index = $s->u16($header + 2);
            if (is_null($tupleSize) || is_null($index)) {
                throw new TypographyException("Glyph {$glyph}'s tuple {$t} lies past its variation data.");
            }
            $header += 4;
            $peak = [];
            if (($index & 0x8000) !== 0) {
                for ($i = 0; $i < $axes; $i++, $header += 2) {
                    $v = $s->i16($header);
                    if (is_null($v)) {
                        throw new TypographyException("Glyph {$glyph}'s tuple {$t} lies past its variation data.");
                    }
                    $peak[] = $v * 4;
                }
            } else {
                $sharedIdx = $index & 0x0FFF;
                if ($sharedIdx >= $gvar['sharedCount']) {
                    throw new TypographyException("Glyph {$glyph}'s tuple {$t} names shared tuple {$sharedIdx} of {$gvar['sharedCount']}.");
                }
                for ($i = 0; $i < $axes; $i++) {
                    $peak[] = $gvar['shared']->i16(($sharedIdx * $axes + $i) * 2) * 4;
                }
            }
            $start = [];
            $end = [];
            if (($index & 0x4000) !== 0) {
                for ($i = 0; $i < $axes; $i++, $header += 2) {
                    $v = $s->i16($header);
                    if (is_null($v)) {
                        throw new TypographyException("Glyph {$glyph}'s tuple {$t} lies past its variation data.");
                    }
                    $start[] = $v * 4;
                }
                for ($i = 0; $i < $axes; $i++, $header += 2) {
                    $v = $s->i16($header);
                    if (is_null($v)) {
                        throw new TypographyException("Glyph {$glyph}'s tuple {$t} lies past its variation data.");
                    }
                    $end[] = $v * 4;
                }
            }
            $tupleData = $data;
            $data += $tupleSize;
            $apply = self::gvarScalar($axes, $normalized, $index, $peak, $start, $end);
            if ($apply === 0) {
                continue;
            }
            $body = $s->sub($tupleData, $tupleSize);
            if (is_null($body)) {
                throw new TypographyException("Glyph {$glyph}'s tuple {$t} data lies past its variation data.");
            }
            $at = 0;
            if (($index & 0x2000) !== 0) {
                [$all, $points, $nPoints] = self::readPackedPoints($body, $at, $glyph);
            } else {
                $all = $sharedAll;
                $points = $sharedPoints;
                $nPoints = $sharedCount;
            }
            $deltasCount = $all ? $count : $nPoints;
            $tx = self::readPackedDeltas($body, $at, $deltasCount, $glyph, $t);
            $ty = self::readPackedDeltas($body, $at, $deltasCount, $glyph, $t);
            if ($all) {
                for ($j = 0; $j < $count; $j++) {
                    $dx[$j] += PHPFontBytes::mulFix($tx[$j], $apply);
                    $dy[$j] += PHPFontBytes::mulFix($ty[$j], $apply);
                }
            } else {
                FFI::memset($touched, 0, $count);
                FFI::memcpy($out, $in, 16 * $count);
                for ($j = 0; $j < $nPoints; $j++) {
                    $p = $points[$j];
                    if ($p >= $count) {
                        continue;
                    }
                    $touched[$p] = 1;
                    $out[$p * 2] += PHPFontBytes::mulFix($tx[$j], $apply);
                    $out[$p * 2 + 1] += PHPFontBytes::mulFix($ty[$j], $apply);
                }
                self::gvarIup($ends, $contours, $touched, $in, $out);
                for ($j = 0; $j < $count; $j++) {
                    $dx[$j] += $out[$j * 2] - $in[$j * 2];
                    $dy[$j] += $out[$j * 2 + 1] - $in[$j * 2 + 1];
                }
            }
        }

        return [$dx, $dy];
    }

    /**
     * @param list<int> $c
     * @param list<int> $peak
     * @param list<int> $start
     * @param list<int> $end
     */
    private static function gvarScalar(int $axes, array $c, int $index, array $peak, array $start, array $end): int
    {
        $apply = 0x10000;
        $intermediate = ($index & 0x4000) !== 0;
        for ($i = 0; $i < $axes; $i++) {
            if ($peak[$i] === 0) {
                continue;
            }
            if ($c[$i] === 0) {
                return 0;
            }
            if ($c[$i] === $peak[$i]) {
                continue;
            }
            if (! $intermediate) {
                $lo = $peak[$i] < 0 ? $peak[$i] : 0;
                $hi = $peak[$i] > 0 ? $peak[$i] : 0;
                if ($c[$i] < $lo || $c[$i] > $hi) {
                    return 0;
                }
                $apply = PHPFontBytes::mulDiv($apply, $c[$i], $peak[$i]);
            } else {
                if ($c[$i] <= $start[$i] || $c[$i] >= $end[$i]) {
                    return 0;
                }
                $apply = $c[$i] < $peak[$i]
                    ? PHPFontBytes::mulDiv($apply, $c[$i] - $start[$i], $peak[$i] - $start[$i])
                    : PHPFontBytes::mulDiv($apply, $end[$i] - $c[$i], $end[$i] - $peak[$i]);
            }
        }

        return $apply;
    }

    /** @return array{bool, ?CData, int} whether every point is meant, else the points, int32_t, and how many */
    private static function readPackedPoints(PHPFontBytes $s, int &$at, int $glyph): array
    {
        $b = $s->u8($at++);
        if (is_null($b)) {
            throw new TypographyException("Glyph {$glyph}'s point numbers do not fit in its variation data.");
        }
        if ($b === 0) {
            return [true, null, 0];
        }
        $n = $b;
        if (($b & 0x80) !== 0) {
            $lo = $s->u8($at++);
            if (is_null($lo)) {
                throw new TypographyException("Glyph {$glyph}'s point numbers do not fit in its variation data.");
            }
            $n = (($b & 0x7F) << 8) | $lo;
        }
        $points = PHPMemory::owned('int32_t', $n);
        $read = 0;
        $first = 0;
        while ($read < $n) {
            $run = $s->u8($at++);
            if (is_null($run)) {
                throw new TypographyException("Glyph {$glyph}'s point numbers do not fit in its variation data.");
            }
            $words = ($run & 0x80) !== 0;
            $run &= 0x7F;
            for ($j = 0; $j <= $run && $read < $n; $j++) {
                if ($words) {
                    $v = $s->u16($at);
                    if (is_null($v)) {
                        throw new TypographyException("Glyph {$glyph}'s point numbers do not fit in its variation data.");
                    }
                    $at += 2;
                } else {
                    $v = $s->u8($at++);
                    if (is_null($v)) {
                        throw new TypographyException("Glyph {$glyph}'s point numbers do not fit in its variation data.");
                    }
                }
                $first = ($first + $v) & 0xFFFF;
                $points[$read++] = $first;
            }
        }

        return [false, $points, $n];
    }

    /** @return CData int64_t, $count of them */
    private static function readPackedDeltas(PHPFontBytes $s, int &$at, int $count, int $glyph, int $tuple): CData
    {
        $out = PHPMemory::owned('int64_t', $count);
        $read = 0;
        while ($read < $count) {
            $run = $s->u8($at++);
            if (is_null($run)) {
                throw new TypographyException("Glyph {$glyph}'s tuple {$tuple} deltas do not fit in its data.");
            }
            $n = ($run & 0x3F) + 1;
            if ($read + $n > $count) {
                throw new TypographyException("Glyph {$glyph}'s tuple {$tuple} deltas do not fit in its data.");
            }
            for ($j = 0; $j < $n; $j++) {
                if (($run & 0x80) !== 0) {
                    $out[$read++] = 0;
                } elseif (($run & 0x40) !== 0) {
                    $v = $s->i16($at);
                    if (is_null($v)) {
                        throw new TypographyException("Glyph {$glyph}'s tuple {$tuple} deltas do not fit in its data.");
                    }
                    $at += 2;
                    $out[$read++] = $v * 65536;
                } else {
                    $v = $s->i8($at++);
                    if (is_null($v)) {
                        throw new TypographyException("Glyph {$glyph}'s tuple {$tuple} deltas do not fit in its data.");
                    }
                    $out[$read++] = $v * 65536;
                }
            }
        }

        return $out;
    }

    private static function gvarInterpolate(int $p1, int $p2, int $ref1, int $ref2, int $axis, CData $in, CData $out): void
    {
        if ($p1 > $p2) {
            return;
        }
        if ($in[$ref1 * 2 + $axis] > $in[$ref2 * 2 + $axis]) {
            [$ref1, $ref2] = [$ref2, $ref1];
        }
        $in1 = $in[$ref1 * 2 + $axis];
        $in2 = $in[$ref2 * 2 + $axis];
        $out1 = $out[$ref1 * 2 + $axis];
        $out2 = $out[$ref2 * 2 + $axis];
        $d1 = $out1 - $in1;
        $d2 = $out2 - $in2;
        if ($in1 === $in2 && $out1 !== $out2) {
            return;
        }
        $scale = $in1 !== $in2 ? PHPFontBytes::divFix($out2 - $out1, $in2 - $in1) : 0;
        for ($p = $p1; $p <= $p2; $p++) {
            $v = $in[$p * 2 + $axis];
            if ($v <= $in1) {
                $v += $d1;
            } elseif ($v >= $in2) {
                $v += $d2;
            } else {
                $v = $out1 + PHPFontBytes::mulFix($v - $in1, $scale);
            }
            $out[$p * 2 + $axis] = $v;
        }
    }

    private static function gvarIup(CData $ends, int $contours, CData $touched, CData $in, CData $out): void
    {
        $point = 0;
        for ($c = 0; $c < $contours; $c++) {
            $end = $ends[$c];
            $first = $point;
            while ($point <= $end && $touched[$point] === 0) {
                $point++;
            }
            if ($point <= $end) {
                $firstDelta = $point;
                $cur = $point;
                $point++;
                while ($point <= $end) {
                    if ($touched[$point] === 1) {
                        for ($k = 0; $k < 2; $k++) {
                            self::gvarInterpolate($cur + 1, $point - 1, $cur, $point, $k, $in, $out);
                        }
                        $cur = $point;
                    }
                    $point++;
                }
                if ($cur === $firstDelta) {
                    $ddx = $out[$cur * 2] - $in[$cur * 2];
                    $ddy = $out[$cur * 2 + 1] - $in[$cur * 2 + 1];
                    if ($ddx !== 0 || $ddy !== 0) {
                        for ($p = $first; $p <= $end; $p++) {
                            if ($p !== $cur) {
                                $out[$p * 2] += $ddx;
                                $out[$p * 2 + 1] += $ddy;
                            }
                        }
                    }
                } else {
                    for ($k = 0; $k < 2; $k++) {
                        self::gvarInterpolate($cur + 1, $end, $cur, $firstDelta, $k, $in, $out);
                        if ($firstDelta > 0) {
                            self::gvarInterpolate($first, $firstDelta - 1, $cur, $firstDelta, $k, $in, $out);
                        }
                    }
                }
            }
            $point = $end + 1;
        }
    }
}
