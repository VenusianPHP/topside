<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * OpenType 'cmap' table reader (formats 0, 4, 6, 12, 13 and format 14 Unicode Variation Sequences) plus sorted
 * codepoint range extraction, matching ext-letters' src/cmap.c.
 */
final class PHPCmap
{
    private function __construct(
        public readonly int $format,
        private readonly PHPFontBytes $subtable,
        private readonly ?PHPFontBytes $uvs,
    ) {}

    public static function read(PHPSfnt $sfnt): ?self
    {
        $t = $sfnt->table('cmap');
        if (is_null($t)) {
            return null;
        }
        $num = $t->u16(2);
        if (is_null($num)) {
            return null;
        }

        $bestRank = 0;
        $bestFormat = 0;
        $bestSub = null;
        $uvs = null;
        for ($i = 0; $i < $num; $i++) {
            $rec = 4 + $i * 8;
            $platform = $t->u16($rec);
            $encoding = $t->u16($rec + 2);
            $offset = $t->u32($rec + 4);
            if (is_null($offset)) {
                break;
            }
            if ($offset >= $t->length) {
                continue;
            }
            $sub = $t->sub($offset, $t->length - $offset);
            if (is_null($sub)) {
                continue;
            }
            $format = $sub->u16(0);
            if (is_null($format)) {
                continue;
            }
            if ($format === 14 && $platform === 0 && $encoding === 5 && is_null($uvs)) {
                $len = $sub->u32(2);
                if (! is_null($len) && $len >= 10 && $len <= $sub->length) {
                    $uvs = $sub->sub(0, $len);
                }
                continue;
            }
            $rank = self::rank($platform, $encoding, $format);
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $bestFormat = $format;
                $bestSub = $sub;
            }
        }
        if ($bestRank === 0 || is_null($bestSub)) {
            return null;
        }

        return new self($bestFormat, $bestSub, $uvs);
    }

    public function glyph(int $cp): int
    {
        return match ($this->format) {
            12 => $this->format12_13($cp, false),
            13 => $this->format12_13($cp, true),
            4 => $this->format4($this->format4Layout(), $cp),
            6 => $this->format6($cp),
            0 => $cp >= 0 && $cp < 256 ? ($this->subtable->u8(6 + $cp) ?? 0) : 0,
            default => 0,
        };
    }

    /**
     * Format 14 lookup: returns [status, glyph] where status is 1 (non-default glyph), 2 (default UVS), or 0 (none).
     *
     * @return array{int, int}
     */
    public function variation(int $cp, int $vs): array
    {
        if (is_null($this->uvs)) {
            return [0, 0];
        }
        $numRecs = $this->uvs->u32(6);
        if (is_null($numRecs) || $numRecs * 11 + 10 > $this->uvs->length) {
            return [0, 0];
        }
        $lo = 0;
        $hi = $numRecs;
        $defOff = 0;
        $nonDefOff = 0;
        $found = false;
        while ($lo < $hi) {
            $mid = $lo + intdiv($hi - $lo, 2);
            $at = 10 + $mid * 11;
            $sel = $this->uvs->u24($at);
            if ($vs < $sel) {
                $hi = $mid;
            } elseif ($vs > $sel) {
                $lo = $mid + 1;
            } else {
                $defOff = $this->uvs->u32($at + 3);
                $nonDefOff = $this->uvs->u32($at + 7);
                $found = true;
                break;
            }
        }
        if (! $found) {
            return [0, 0];
        }
        if ($nonDefOff !== 0) {
            $n = $this->uvs->u32($nonDefOff);
            if (! is_null($n) && $nonDefOff + 4 + $n * 5 <= $this->uvs->length) {
                $a = 0;
                $b = $n;
                while ($a < $b) {
                    $m = $a + intdiv($b - $a, 2);
                    $p = $nonDefOff + 4 + $m * 5;
                    $u = $this->uvs->u24($p);
                    if ($cp < $u) {
                        $b = $m;
                    } elseif ($cp > $u) {
                        $a = $m + 1;
                    } else {
                        return [1, $this->uvs->u16($p + 3)];
                    }
                }
            }
        }
        if ($defOff !== 0) {
            $n = $this->uvs->u32($defOff);
            if (! is_null($n) && $defOff + 4 + $n * 4 <= $this->uvs->length) {
                $a = 0;
                $b = $n;
                while ($a < $b) {
                    $m = $a + intdiv($b - $a, 2);
                    $p = $defOff + 4 + $m * 4;
                    $start = $this->uvs->u24($p);
                    $extra = $this->uvs->u8($p + 3);
                    if ($cp < $start) {
                        $b = $m;
                    } elseif ($cp > $start + $extra) {
                        $a = $m + 1;
                    } else {
                        return [2, 0];
                    }
                }
            }
        }

        return [0, 0];
    }

    /**
     * The code points the subtable maps to a glyph other than 0, as sorted inclusive [start, end] ranges joined where
     * they touch, with ext-letters' src/cmap.c lt_cmap_ranges() in 32-bit arithmetic: format 12 and 13 by their groups,
     * format 6 and 0 each code point, and format 4 each code point from 0 to 0xFFFF asked of glyph()'s lookup once, so
     * its coverage is what that lookup maps and costs 65,536 lookups whatever the segments say.
     *
     * @return list<array{int, int}>
     */
    public function ranges(): array
    {
        $raw = [];
        if ($this->format === 12 || $this->format === 13) {
            $num = $this->subtable->u32(12);
            if (is_null($num)) {
                return [];
            }
            if ($num * 12 + 16 > $this->subtable->length) {
                $num = intdiv($this->subtable->length - 16, 12);
            }
            for ($i = 0; $i < $num; $i++) {
                $at = 16 + $i * 12;
                $start = $this->subtable->u32($at);
                $end = $this->subtable->u32($at + 4);
                $glyph = $this->subtable->u32($at + 8);
                if ($start > $end) {
                    continue;
                }
                if ($this->format === 13) {
                    if ($glyph !== 0) {
                        self::push($raw, $start, $end);
                    }
                } else {
                    // A group whose first code point maps to glyph 0 covers from the next; one of a single such code
                    // point covers nothing.
                    if ($glyph !== 0 || $start !== $end) {
                        self::push($raw, $glyph === 0 ? $start + 1 : $start, $end);
                    }
                }
            }
        } elseif ($this->format === 4) {
            $layout = $this->format4Layout();
            $runStart = 0;
            $inRun = false;
            for ($cp = 0; $cp <= 0xFFFF; $cp++) {
                $mapped = $this->format4($layout, $cp) !== 0;
                if ($mapped && ! $inRun) {
                    $runStart = $cp;
                    $inRun = true;
                } elseif (! $mapped && $inRun) {
                    self::push($raw, $runStart, $cp - 1);
                    $inRun = false;
                }
            }
            if ($inRun) {
                self::push($raw, $runStart, 0xFFFF);
            }
        } elseif ($this->format === 6) {
            $first = $this->subtable->u16(6);
            $cnt = $this->subtable->u16(8);
            if (! is_null($first) && ! is_null($cnt)) {
                for ($i = 0; $i < $cnt; $i++) {
                    $gid = $this->subtable->u16(10 + $i * 2);
                    if (! is_null($gid) && $gid !== 0) {
                        self::push($raw, $first + $i, $first + $i);
                    }
                }
            }
        } elseif ($this->format === 0) {
            for ($cp = 0; $cp < 256; $cp++) {
                $gid = $this->subtable->u8(6 + $cp);
                if (! is_null($gid) && $gid !== 0) {
                    self::push($raw, $cp, $cp);
                }
            }
        }

        if (count($raw) <= 1) {
            return $raw;
        }
        usort($raw, static fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        $w = 0;
        for ($i = 1, $n = count($raw); $i < $n; $i++) {
            if ($raw[$i][0] <= $raw[$w][1] + 1) {
                if ($raw[$i][1] > $raw[$w][1]) {
                    $raw[$w][1] = $raw[$i][1];
                }
            } else {
                $raw[++$w] = $raw[$i];
            }
        }

        return array_slice($raw, 0, $w + 1);
    }

    /** @param list<array{int, int}> $ranges */
    public static function rangesHave(array $ranges, int $cp): bool
    {
        $lo = 0;
        $hi = count($ranges);
        while ($lo < $hi) {
            $mid = $lo + intdiv($hi - $lo, 2);
            if ($cp < $ranges[$mid][0]) {
                $hi = $mid;
            } elseif ($cp > $ranges[$mid][1]) {
                $lo = $mid + 1;
            } else {
                return true;
            }
        }

        return false;
    }

    private static function rank(int $platform, int $encoding, int $format): int
    {
        if ($format === 12 || $format === 13) {
            if ($platform === 3 && $encoding === 10) {
                return 100;
            }
            if ($platform === 0 && ($encoding === 4 || $encoding === 6)) {
                return 95;
            }
            if ($platform === 0 || $platform === 3) {
                return 90;
            }
        }
        if ($format === 4) {
            if ($platform === 3 && $encoding === 1) {
                return 80;
            }
            if ($platform === 0 && $encoding === 3) {
                return 75;
            }
            if ($platform === 0) {
                return 70;
            }
            if ($platform === 3 && $encoding === 0) {
                return 50;
            }
        }
        if ($format === 6 && ($platform === 0 || $platform === 3 || ($platform === 1 && $encoding === 0))) {
            return 40;
        }
        if ($format === 0 && ($platform === 0 || ($platform === 1 && $encoding === 0))) {
            return 30;
        }

        return 0;
    }

    /**
     * A range [start, end] added to those found, joined with the last one where it touches or overlaps it, the end
     * past it kept in 32 bits as src/cmap.c keeps it.
     *
     * @param list<array{int, int}> $ranges
     */
    private static function push(array &$ranges, int $start, int $end): void
    {
        if ($start > $end) {
            return;
        }
        $last = count($ranges) - 1;
        if ($last >= 0 && $start <= $ranges[$last][1] + 1 && $end >= $ranges[$last][0]) {
            if ($end > $ranges[$last][1]) {
                $ranges[$last][1] = $end;
            }
            if ($start < $ranges[$last][0]) {
                $ranges[$last][0] = $start;
            }

            return;
        }
        $ranges[] = [$start, $end];
    }

    /**
     * Where a format 4 subtable's arrays start: the segment count and the offsets of endCode, startCode, idDelta and
     * idRangeOffset; null when its segCountX2 is not even and 2 or more, or its arrays run past it.
     *
     * @return array{int, int, int, int, int}|null
     */
    private function format4Layout(): ?array
    {
        $segX2 = $this->subtable->u16(6);
        if (is_null($segX2) || $segX2 < 2 || ($segX2 & 1) !== 0) {
            return null;
        }
        $segCount = intdiv($segX2, 2);
        $endOff = 14;
        $startOff = $endOff + $segCount * 2 + 2;
        $deltaOff = $startOff + $segCount * 2;
        $rangeOff = $deltaOff + $segCount * 2;
        if ($rangeOff + $segCount * 2 > $this->subtable->length) {
            return null;
        }

        return [$segCount, $endOff, $startOff, $deltaOff, $rangeOff];
    }

    /**
     * The glyph of a code point in a format 4 subtable: the first segment whose end is at or past it, which must hold
     * it, then idDelta, or the glyph id idRangeOffset points to and idDelta, each modulo 65536.
     *
     * @param array{int, int, int, int, int}|null $layout
     */
    private function format4(?array $layout, int $cp): int
    {
        if ($cp < 0 || $cp > 0xFFFF || is_null($layout)) {
            return 0;
        }
        [$segCount, $endOff, $startOff, $deltaOff, $rangeOff] = $layout;
        $lo = 0;
        $hi = $segCount;
        while ($lo < $hi) {
            $mid = $lo + intdiv($hi - $lo, 2);
            if ($this->subtable->u16($endOff + $mid * 2) < $cp) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }
        if ($lo >= $segCount) {
            return 0;
        }
        $start = $this->subtable->u16($startOff + $lo * 2);
        $end = $this->subtable->u16($endOff + $lo * 2);
        if ($cp < $start || $cp > $end) {
            return 0;
        }
        $delta = $this->subtable->u16($deltaOff + $lo * 2);
        $roff = $this->subtable->u16($rangeOff + $lo * 2);
        if ($roff === 0) {
            return ($cp + $delta) & 0xFFFF;
        }
        $gid = $this->subtable->u16($rangeOff + $lo * 2 + $roff + ($cp - $start) * 2);
        if (is_null($gid) || $gid === 0) {
            return 0;
        }

        return ($gid + $delta) & 0xFFFF;
    }

    private function format12_13(int $cp, bool $is13): int
    {
        $num = $this->subtable->u32(12);
        if (is_null($num)) {
            return 0;
        }
        if ($num * 12 + 16 > $this->subtable->length) {
            $num = intdiv(max(0, $this->subtable->length - 16), 12);
        }
        $lo = 0;
        $hi = $num;
        while ($lo < $hi) {
            $mid = $lo + intdiv($hi - $lo, 2);
            $at = 16 + $mid * 12;
            $start = $this->subtable->u32($at);
            $end = $this->subtable->u32($at + 4);
            if ($cp < $start) {
                $hi = $mid;
            } elseif ($cp > $end) {
                $lo = $mid + 1;
            } else {
                $glyph = $this->subtable->u32($at + 8);

                return $is13 ? $glyph : ($glyph + ($cp - $start)) & 0xFFFFFFFF;
            }
        }

        return 0;
    }

    private function format6(int $cp): int
    {
        $first = $this->subtable->u16(6);
        $cnt = $this->subtable->u16(8);
        if (is_null($first) || is_null($cnt) || $cp < $first || $cp >= $first + $cnt) {
            return 0;
        }

        return $this->subtable->u16(10 + ($cp - $first) * 2) ?? 0;
    }
}
