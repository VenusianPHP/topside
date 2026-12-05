<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * OpenType GPOS lookups, as the c shaper applies them: Single (1), Pair (2), Cursive (3), Mark to Base (4), Mark to
 * Ligature (5), Mark to Mark (6), Context (7), Chaining Context (8) and Extension (9); and the attachments they make,
 * added up once the lookups have run.
 */
final class PHPGpos
{
    private const int MAX_DEPTH = 64;

    /**
     * A lookup applied over the whole buffer from the first glyph on. A subtable that applies says where the lookup
     * goes on, past what it matched; where none applies, the lookup goes on at the next glyph.
     *
     * @param ?list<int> $coords normalized 16.16 coordinates
     */
    public static function applyLookup(PHPFontBytes $gpos, PHPOpenTypeLayout $gdef, ?array $coords, PHPShapedBuffer $buf, int $index): void
    {
        $info = $buf->stop === PHPShapedBuffer::OK && $buf->count() > 0 ? PHPOpenTypeLayout::lookup($gpos, $index) : null;
        if (is_null($info)) {
            return;
        }
        ['type' => $type, 'flag' => $flag, 'markSet' => $markSet, 'lookup' => $lookup, 'subtables' => $subtables] = $info;
        $lookupType = PHPOpenTypeLayout::lookupType($type, 9, $lookup, $subtables);
        if ($lookupType === 0) {
            return;
        }
        $pos = 0;
        while ($pos < $buf->count() && $buf->stop === PHPShapedBuffer::OK) {
            if ($gdef->skip($flag, $markSet, $buf->items[$pos]['glyph'], $buf->items[$pos]['klass'])
                || ! self::try($gpos, $gdef, $coords, $buf, $type, $lookupType, $lookup, $subtables, $flag, $markSet, $pos, 0)) {
                $pos++;
            }
        }
    }

    /**
     * Adds to each glyph the offset of the glyph it is attached to, once each and at most 64 links deep: that glyph's
     * own first. A cursive link adds its y offset. A mark adds its x and y offsets, and the advances between: left to
     * right it loses the advances from its base up to itself, right to left it gains those after its base up to and
     * with itself.
     */
    public static function resolveAttachments(PHPShapedBuffer $buf): void
    {
        $count = $buf->count();
        for ($i = 0; $i < $count; $i++) {
            self::resolveOne($buf, $i, 64);
        }
    }

    private static function resolveOne(PHPShapedBuffer $buf, int $i, int $nesting): void
    {
        $chain = $buf->items[$i]['attachTo'];
        $type = $buf->items[$i]['attachType'];
        if ($chain === 0) {
            return;
        }
        $buf->items[$i]['attachTo'] = 0;
        $j = $i + $chain;
        if ($j < 0 || $j >= $buf->count() || $nesting === 0) {
            return;
        }
        self::resolveOne($buf, $j, $nesting - 1);
        if ($type === 2) {
            $buf->items[$i]['yOffset'] += $buf->items[$j]['yOffset'];

            return;
        }
        $buf->items[$i]['xOffset'] += $buf->items[$j]['xOffset'];
        $buf->items[$i]['yOffset'] += $buf->items[$j]['yOffset'];
        if ($j > $i) {
            return;
        }
        if (! $buf->rtl) {
            for ($k = $j; $k < $i; $k++) {
                $buf->items[$i]['xOffset'] -= $buf->items[$k]['xAdvance'];
                $buf->items[$i]['yOffset'] -= $buf->items[$k]['yAdvance'];
            }
        } else {
            for ($k = $j + 1; $k <= $i; $k++) {
                $buf->items[$i]['xOffset'] += $buf->items[$k]['xAdvance'];
                $buf->items[$i]['yOffset'] += $buf->items[$k]['yAdvance'];
            }
        }
    }

    /**
     * A lookup applied at one place from a context or chaining rule, spending one of the buffer's ops.
     *
     * @param ?list<int> $coords
     */
    private static function applyAt(PHPFontBytes $gpos, PHPOpenTypeLayout $gdef, ?array $coords, PHPShapedBuffer $buf, int $index, int &$pos, int $depth): bool
    {
        if ($buf->stop !== PHPShapedBuffer::OK || $depth >= self::MAX_DEPTH || $pos >= $buf->count()) {
            return false;
        }
        if ($buf->opsLeft === 0) {
            $buf->stop = PHPShapedBuffer::TOO_DEEP;

            return false;
        }
        $buf->opsLeft--;
        $info = PHPOpenTypeLayout::lookup($gpos, $index);
        if (is_null($info)) {
            return false;
        }
        ['type' => $type, 'flag' => $flag, 'markSet' => $markSet, 'lookup' => $lookup, 'subtables' => $subtables] = $info;
        $lookupType = PHPOpenTypeLayout::lookupType($type, 9, $lookup, $subtables);
        if ($lookupType === 0 || $gdef->skip($flag, $markSet, $buf->items[$pos]['glyph'], $buf->items[$pos]['klass'])) {
            return false;
        }

        return self::try($gpos, $gdef, $coords, $buf, $type, $lookupType, $lookup, $subtables, $flag, $markSet, $pos, $depth);
    }

    /**
     * Tries a lookup's subtables at $pos, in order, until one applies; each subtable as the lookup's type.
     *
     * @param ?list<int> $coords
     */
    private static function try(
        PHPFontBytes $gpos,
        PHPOpenTypeLayout $gdef,
        ?array $coords,
        PHPShapedBuffer $buf,
        int $type,
        int $lookupType,
        PHPFontBytes $lookup,
        int $subtables,
        int $flag,
        int $markSet,
        int &$pos,
        int $depth,
    ): bool {
        for ($s = 0; $s < $subtables; $s++) {
            $sub = PHPOpenTypeLayout::subtable($lookup, $s);
            if (is_null($sub)) {
                continue;
            }
            [$resolved, $inner] = PHPOpenTypeLayout::resolved($type, 9, $sub);
            if ($resolved !== $lookupType) {
                continue;
            }
            $applied = match ($lookupType) {
                1 => self::single($inner, $gdef, $coords, $buf, $pos),
                2 => self::pair($inner, $gdef, $coords, $flag, $markSet, $buf, $pos),
                3 => self::cursive($inner, $gdef, $coords, $flag, $markSet, $buf, $pos),
                4 => self::markToBase($inner, $gdef, $coords, $buf, $pos),
                5 => self::markToLigature($inner, $gdef, $coords, $buf, $pos),
                6 => self::markToMark($inner, $gdef, $coords, $flag, $markSet, $buf, $pos),
                7 => self::context($gpos, $inner, $gdef, $coords, $flag, $markSet, $buf, $pos, $depth),
                8 => self::chaining($gpos, $inner, $gdef, $coords, $flag, $markSet, $buf, $pos, $depth),
                default => false,
            };
            if ($applied) {
                return true;
            }
        }

        return false;
    }

    private static function valueRecordSize(int $format): int
    {
        $n = 0;
        for ($b = 0; $b < 8; $b++) {
            if (($format & (1 << $b)) !== 0) {
                $n += 2;
            }
        }

        return $n;
    }

    /**
     * Adds a ValueRecord read from $base at $at to a glyph; its device offsets are from $base.
     *
     * @param array<string, int|bool> $g
     * @param ?list<int> $coords
     */
    private static function valueRecord(PHPFontBytes $base, int $at, int $format, PHPOpenTypeLayout $gdef, ?array $coords, array &$g): void
    {
        foreach ([0x0001 => 'xOffset', 0x0002 => 'yOffset', 0x0004 => 'xAdvance', 0x0008 => 'yAdvance'] as $bit => $field) {
            if (($format & $bit) !== 0) {
                $g[$field] += $base->i16($at) ?? 0;
                $at += 2;
            }
        }
        foreach ([0x0010 => 'xOffset', 0x0020 => 'yOffset', 0x0040 => 'xAdvance', 0x0080 => 'yAdvance'] as $bit => $field) {
            if (($format & $bit) !== 0) {
                $off = $base->u16($at);
                if (! is_null($off) && $off !== 0 && $off < $base->length) {
                    $g[$field] += $gdef->deviceDelta($base, $off, $coords);
                }
                $at += 2;
            }
        }
    }

    /**
     * An anchor at $off from $base, with its format 3 device deltas; null where it does not hold.
     *
     * @param ?list<int> $coords
     * @return ?array{int, int}
     */
    private static function anchor(PHPFontBytes $base, int $off, PHPOpenTypeLayout $gdef, ?array $coords): ?array
    {
        if ($off === 0 || $off + 6 > $base->length) {
            return null;
        }
        $a = $base->from($off);
        $fmt = $a->u16(0);
        $x = $a->i16(2);
        $y = $a->i16(4);
        if ($fmt === 3) {
            $xOff = $a->u16(6);
            if (! is_null($xOff) && $xOff !== 0 && $xOff < $a->length) {
                $x += $gdef->deviceDelta($a, $xOff, $coords);
            }
            $yOff = $a->u16(8);
            if (! is_null($yOff) && $yOff !== 0 && $yOff < $a->length) {
                $y += $gdef->deviceDelta($a, $yOff, $coords);
            }
        }

        return [$x, $y];
    }

    /** @param ?list<int> $coords */
    private static function single(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, ?array $coords, PHPShapedBuffer $buf, int &$pos): bool
    {
        $fmt = $sub->u16(0);
        $covOff = $sub->u16(2);
        $vf = $sub->u16(4);
        if (is_null($fmt) || is_null($covOff) || is_null($vf) || $covOff >= $sub->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
        if ($ci < 0) {
            return false;
        }
        $size = self::valueRecordSize($vf);
        if ($fmt === 1) {
            if (6 + $size > $sub->length) {
                return false;
            }
            self::valueRecord($sub, 6, $vf, $gdef, $coords, $buf->items[$pos]);
            $pos++;

            return true;
        }
        if ($fmt === 2) {
            $count = $sub->u16(6);
            if (is_null($count) || $ci >= $count || 8 + ($ci + 1) * $size > $sub->length) {
                return false;
            }
            self::valueRecord($sub, 8 + $ci * $size, $vf, $gdef, $coords, $buf->items[$pos]);
            $pos++;

            return true;
        }

        return false;
    }

    /** @param ?list<int> $coords */
    private static function pair(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, ?array $coords, int $flag, int $markSet, PHPShapedBuffer $buf, int &$pos): bool
    {
        $fmt = $sub->u16(0);
        $covOff = $sub->u16(2);
        $vf1 = $sub->u16(4);
        $vf2 = $sub->u16(6);
        if (is_null($fmt) || is_null($covOff) || is_null($vf1) || is_null($vf2) || $covOff >= $sub->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
        if ($ci < 0) {
            return false;
        }
        $next = $buf->next($gdef, $flag, $markSet, $pos + 1);
        if ($next < 0) {
            return false;
        }
        $s1 = self::valueRecordSize($vf1);
        $s2 = self::valueRecordSize($vf2);
        if ($fmt === 1) {
            $setCount = $sub->u16(8);
            $setOff = is_null($setCount) || $ci >= $setCount ? null : $sub->u16(10 + $ci * 2);
            if (is_null($setOff) || $setOff >= $sub->length) {
                return false;
            }
            $set = $sub->from($setOff);
            $count = $set->u16(0);
            $stride = 2 + $s1 + $s2;
            if (is_null($count) || 2 + $count * $stride > $set->length) {
                return false;
            }
            $second = $buf->items[$next]['glyph'];
            $lo = 0;
            $hi = $count;
            while ($lo < $hi) {
                $mid = $lo + intdiv($hi - $lo, 2);
                $g2 = $set->u16(2 + $mid * $stride);
                if ($second < $g2) {
                    $hi = $mid;
                } elseif ($second > $g2) {
                    $lo = $mid + 1;
                } else {
                    // The records' device offsets are from the subtable, as the c shaper reads them.
                    $rec = $setOff + 2 + $mid * $stride;
                    self::valueRecord($sub, $rec + 2, $vf1, $gdef, $coords, $buf->items[$pos]);
                    self::valueRecord($sub, $rec + 2 + $s1, $vf2, $gdef, $coords, $buf->items[$next]);
                    $pos = $vf2 !== 0 ? $next + 1 : $pos + 1;

                    return true;
                }
            }

            return false;
        }
        if ($fmt === 2) {
            $cd1Off = $sub->u16(8);
            $cd2Off = $sub->u16(10);
            $c1Count = $sub->u16(12);
            $c2Count = $sub->u16(14);
            if (is_null($cd1Off) || is_null($cd2Off) || is_null($c1Count) || is_null($c2Count)
                || $cd1Off >= $sub->length || $cd2Off >= $sub->length) {
                return false;
            }
            $k1 = PHPOpenTypeLayout::classDef($sub->from($cd1Off), $buf->items[$pos]['glyph']);
            $k2 = PHPOpenTypeLayout::classDef($sub->from($cd2Off), $buf->items[$next]['glyph']);
            if ($k1 >= $c1Count || $k2 >= $c2Count) {
                return false;
            }
            $recSize = $s1 + $s2;
            $recOff = 16 + ($k1 * $c2Count + $k2) * $recSize;
            if ($recOff + $recSize > $sub->length) {
                return false;
            }
            self::valueRecord($sub, $recOff, $vf1, $gdef, $coords, $buf->items[$pos]);
            self::valueRecord($sub, $recOff + $s1, $vf2, $gdef, $coords, $buf->items[$next]);
            $pos = $vf2 !== 0 ? $next + 1 : $pos + 1;

            return true;
        }

        return false;
    }

    /**
     * Turns the cursive links reached from glyph $i to point back the other way, so the tree it belonged to hangs from
     * its new parent. Walking from $i, each glyph's link is taken off and followed while it is cursive and does not
     * reach the new parent; then, last first, each link a -> b is set on b as b -> a, with b's y offset a's negated.
     */
    private static function reverseCursive(PHPShapedBuffer $buf, int $i, int $newParent): void
    {
        $count = $buf->count();
        $path = [];
        $at = $i;
        while (count($path) < $count) {
            $chain = $buf->items[$at]['attachTo'];
            if ($chain === 0 || $buf->items[$at]['attachType'] !== 2) {
                break;
            }
            $buf->items[$at]['attachTo'] = 0;
            $next = $at + $chain;
            if ($next < 0 || $next >= $count || $next === $newParent) {
                break;
            }
            $path[] = $at;
            $at = $next;
        }
        $path[] = $at;
        for ($k = count($path) - 1; $k > 0; $k--) {
            $from = $path[$k - 1];
            $to = $path[$k];
            $buf->items[$to]['yOffset'] = -$buf->items[$from]['yOffset'];
            $buf->items[$to]['attachTo'] = $from - $to;
            $buf->items[$to]['attachType'] = 2;
        }
    }

    /**
     * Cursive attachment, applied at the glyph with an entry anchor: the glyph before it, as the lookup's flag skips,
     * must have an exit anchor. Along the line, left to right, the earlier glyph's advance becomes its exit x plus its
     * x offset, and the later one's advance and x offset lose its entry x plus its x offset; right to left, the
     * earlier glyph's advance and x offset lose its exit x plus its x offset, and the later one's advance becomes its
     * entry x plus its x offset. Across the line, the later glyph is linked to the earlier one with y offset exit y
     * less entry y, or with the lookup's RightToLeft flag the earlier to the later with entry y less exit y; a glyph
     * linked already has its old links turned to its new parent first.
     *
     * @param ?list<int> $coords
     */
    private static function cursive(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, ?array $coords, int $flag, int $markSet, PHPShapedBuffer $buf, int &$pos): bool
    {
        $covOff = $sub->u16(2);
        $count = $sub->u16(4);
        if ($sub->u16(0) !== 1 || is_null($covOff) || is_null($count) || $covOff >= $sub->length || $pos === 0) {
            return false;
        }
        $cov = $sub->from($covOff);
        $cj = PHPOpenTypeLayout::coverage($cov, $buf->items[$pos]['glyph']);
        $entryOff = $cj < 0 || $cj >= $count ? null : $sub->u16(6 + $cj * 4);
        if (is_null($entryOff) || $entryOff === 0) {
            return false;
        }
        $prev = $buf->prev($gdef, $flag, $markSet, $pos - 1);
        if ($prev < 0) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($cov, $buf->items[$prev]['glyph']);
        $exitOff = $ci < 0 || $ci >= $count ? null : $sub->u16(6 + $ci * 4 + 2);
        if (is_null($exitOff) || $exitOff === 0) {
            return false;
        }
        $exit = self::anchor($sub, $exitOff, $gdef, $coords);
        $entry = self::anchor($sub, $entryOff, $gdef, $coords);
        if (is_null($exit) || is_null($entry)) {
            return false;
        }
        [$exitX, $exitY] = $exit;
        [$entryX, $entryY] = $entry;
        $i = $prev;
        $j = $pos;
        if (! $buf->rtl) {
            $d = $entryX + $buf->items[$j]['xOffset'];
            $buf->items[$i]['xAdvance'] = $exitX + $buf->items[$i]['xOffset'];
            $buf->items[$j]['xAdvance'] -= $d;
            $buf->items[$j]['xOffset'] -= $d;
        } else {
            $d = $exitX + $buf->items[$i]['xOffset'];
            $buf->items[$i]['xAdvance'] -= $d;
            $buf->items[$i]['xOffset'] -= $d;
            $buf->items[$j]['xAdvance'] = $entryX + $buf->items[$j]['xOffset'];
        }
        $child = $i;
        $parent = $j;
        $yOffset = $entryY - $exitY;
        if (($flag & 0x0001) === 0) {
            $child = $j;
            $parent = $i;
            $yOffset = -$yOffset;
        }
        self::reverseCursive($buf, $child, $parent);
        $buf->items[$child]['attachType'] = 2;
        $buf->items[$child]['attachTo'] = $parent - $child;
        $buf->items[$child]['yOffset'] = $yOffset;
        if ($buf->items[$parent]['attachTo'] === -$buf->items[$child]['attachTo']) {
            $buf->items[$parent]['attachTo'] = 0;
            $buf->items[$parent]['yOffset'] = 0;
        }
        $pos++;

        return true;
    }

    /** The glyph a mark attaches to: the nearest before $at that is not a mark, or -1. */
    private static function markBase(PHPShapedBuffer $buf, int $at): int
    {
        for ($i = $at - 1; $i >= 0; $i--) {
            if ($buf->items[$i]['klass'] !== 3) {
                return $i;
            }
        }

        return -1;
    }

    /**
     * The six offsets of a mark attachment subtable's header, each inside it, or null.
     *
     * @return ?array{int, int, int, int, int}
     */
    private static function markHeader(PHPFontBytes $sub): ?array
    {
        $cov1 = $sub->u16(2);
        $cov2 = $sub->u16(4);
        $classes = $sub->u16(6);
        $arr1 = $sub->u16(8);
        $arr2 = $sub->u16(10);
        if ($sub->u16(0) !== 1 || is_null($cov1) || is_null($cov2) || is_null($classes) || is_null($arr1) || is_null($arr2)
            || $cov1 >= $sub->length || $cov2 >= $sub->length || $arr1 >= $sub->length || $arr2 >= $sub->length) {
            return null;
        }

        return [$cov1, $cov2, $classes, $arr1, $arr2];
    }

    /**
     * A mark's class and anchor offset in a MarkArray, or null.
     *
     * @return ?array{int, int}
     */
    private static function markRecord(PHPFontBytes $marks, int $index, int $classes): ?array
    {
        $count = $marks->u16(0);
        $class = $marks->u16(2 + $index * 4);
        $anchor = $marks->u16(2 + $index * 4 + 2);
        if (is_null($count) || $index >= $count || is_null($class) || is_null($anchor) || $class >= $classes) {
            return null;
        }

        return [$class, $anchor];
    }

    /** @param ?list<int> $coords */
    private static function markToBase(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, ?array $coords, PHPShapedBuffer $buf, int &$pos): bool
    {
        $header = self::markHeader($sub);
        if (is_null($header)) {
            return false;
        }
        [$markCovOff, $baseCovOff, $classes, $markArrOff, $baseArrOff] = $header;
        $mi = PHPOpenTypeLayout::coverage($sub->from($markCovOff), $buf->items[$pos]['glyph']);
        if ($mi < 0 || $pos === 0) {
            return false;
        }
        $base = self::markBase($buf, $pos);
        if ($base < 0) {
            return false;
        }
        $bi = PHPOpenTypeLayout::coverage($sub->from($baseCovOff), $buf->items[$base]['glyph']);
        if ($bi < 0) {
            return false;
        }
        $marks = $sub->from($markArrOff);
        $bases = $sub->from($baseArrOff);
        $mark = self::markRecord($marks, $mi, $classes);
        if (is_null($mark)) {
            return false;
        }
        $baseCount = $bases->u16(0);
        $baseAnchorOff = is_null($baseCount) || $bi >= $baseCount ? null : $bases->u16(2 + ($bi * $classes + $mark[0]) * 2);
        if (is_null($baseAnchorOff)) {
            return false;
        }

        return self::attach($buf, $pos, $base, self::anchor($marks, $mark[1], $gdef, $coords), self::anchor($bases, $baseAnchorOff, $gdef, $coords));
    }

    /** @param ?list<int> $coords */
    private static function markToLigature(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, ?array $coords, PHPShapedBuffer $buf, int &$pos): bool
    {
        $header = self::markHeader($sub);
        if (is_null($header)) {
            return false;
        }
        [$markCovOff, $ligCovOff, $classes, $markArrOff, $ligArrOff] = $header;
        $mi = PHPOpenTypeLayout::coverage($sub->from($markCovOff), $buf->items[$pos]['glyph']);
        if ($mi < 0 || $pos === 0) {
            return false;
        }
        $lig = self::markBase($buf, $pos);
        if ($lig < 0) {
            return false;
        }
        $li = PHPOpenTypeLayout::coverage($sub->from($ligCovOff), $buf->items[$lig]['glyph']);
        if ($li < 0) {
            return false;
        }
        $marks = $sub->from($markArrOff);
        $ligs = $sub->from($ligArrOff);
        $mark = self::markRecord($marks, $mi, $classes);
        if (is_null($mark)) {
            return false;
        }
        $ligCount = $ligs->u16(0);
        $attachOff = is_null($ligCount) || $li >= $ligCount ? null : $ligs->u16(2 + $li * 2);
        if (is_null($attachOff) || $attachOff >= $ligs->length) {
            return false;
        }
        $attach = $ligs->from($attachOff);
        $compCount = $attach->u16(0);
        if (is_null($compCount) || $compCount === 0) {
            return false;
        }
        // The component the mark follows, when it belongs to this ligature, else the last.
        $markComp = $buf->items[$pos]['ligComp'];
        $comp = $buf->items[$lig]['ligId'] !== 0 && $buf->items[$lig]['ligId'] === $buf->items[$pos]['ligId'] && $markComp > 0
            ? min($markComp, $compCount) - 1
            : $compCount - 1;
        $ligAnchorOff = $attach->u16(2 + ($comp * $classes + $mark[0]) * 2);
        if (is_null($ligAnchorOff)) {
            return false;
        }

        return self::attach($buf, $pos, $lig, self::anchor($marks, $mark[1], $gdef, $coords), self::anchor($attach, $ligAnchorOff, $gdef, $coords));
    }

    /** @param ?list<int> $coords */
    private static function markToMark(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, ?array $coords, int $flag, int $markSet, PHPShapedBuffer $buf, int &$pos): bool
    {
        $header = self::markHeader($sub);
        if (is_null($header)) {
            return false;
        }
        [$mark1CovOff, $mark2CovOff, $classes, $mark1ArrOff, $mark2ArrOff] = $header;
        $m1i = PHPOpenTypeLayout::coverage($sub->from($mark1CovOff), $buf->items[$pos]['glyph']);
        if ($m1i < 0 || $pos === 0) {
            return false;
        }
        // The mark before it, as the lookup's flag skips but for its three ignore bits: both on the same base, or on
        // the same component of one ligature, or one of them a ligature itself.
        $prev = $buf->prev($gdef, $flag & ~0x000E, $markSet, $pos - 1);
        if ($prev < 0 || $buf->items[$prev]['klass'] !== 3) {
            return false;
        }
        $id1 = $buf->items[$pos]['ligId'];
        $id2 = $buf->items[$prev]['ligId'];
        $comp1 = $buf->items[$pos]['ligComp'];
        $comp2 = $buf->items[$prev]['ligComp'];
        if ($id1 === $id2 ? $id1 !== 0 && $comp1 !== $comp2 : ! (($id1 > 0 && $comp1 === 0) || ($id2 > 0 && $comp2 === 0))) {
            return false;
        }
        $m2i = PHPOpenTypeLayout::coverage($sub->from($mark2CovOff), $buf->items[$prev]['glyph']);
        if ($m2i < 0) {
            return false;
        }
        $marks1 = $sub->from($mark1ArrOff);
        $marks2 = $sub->from($mark2ArrOff);
        $mark = self::markRecord($marks1, $m1i, $classes);
        if (is_null($mark)) {
            return false;
        }
        $count2 = $marks2->u16(0);
        $anchor2Off = is_null($count2) || $m2i >= $count2 ? null : $marks2->u16(2 + ($m2i * $classes + $mark[0]) * 2);
        if (is_null($anchor2Off)) {
            return false;
        }

        return self::attach($buf, $pos, $prev, self::anchor($marks1, $mark[1], $gdef, $coords), self::anchor($marks2, $anchor2Off, $gdef, $coords));
    }

    /**
     * Attaches the mark at $pos to the glyph at $to, its offset the base's anchor less its own, and moves past it.
     *
     * @param ?array{int, int} $markAnchor
     * @param ?array{int, int} $baseAnchor
     */
    private static function attach(PHPShapedBuffer $buf, int &$pos, int $to, ?array $markAnchor, ?array $baseAnchor): bool
    {
        if (is_null($markAnchor) || is_null($baseAnchor)) {
            return false;
        }
        $buf->items[$pos]['xOffset'] = $baseAnchor[0] - $markAnchor[0];
        $buf->items[$pos]['yOffset'] = $baseAnchor[1] - $markAnchor[1];
        $buf->items[$pos]['attachTo'] = $to - $pos;
        $buf->items[$pos]['attachType'] = 1;
        $pos++;

        return true;
    }

    /**
     * Applies a rule's PosLookupRecords at the matched input glyphs.
     *
     * @param ?list<int> $coords
     * @param list<int> $matched
     */
    private static function records(
        PHPFontBytes $gpos,
        PHPOpenTypeLayout $gdef,
        ?array $coords,
        PHPShapedBuffer $buf,
        array $matched,
        PHPFontBytes $records,
        int $at,
        int $count,
        int $depth,
    ): void {
        $n = count($matched);
        for ($r = 0; $r < $count && $buf->stop === PHPShapedBuffer::OK; $r++) {
            $seqIndex = $records->u16($at + $r * 4);
            $lookupIndex = $records->u16($at + $r * 4 + 2);
            if (is_null($seqIndex) || is_null($lookupIndex)) {
                break;
            }
            if ($seqIndex >= $n || $matched[$seqIndex] >= $buf->count()) {
                continue;
            }
            $place = $matched[$seqIndex];
            self::applyAt($gpos, $gdef, $coords, $buf, $lookupIndex, $place, $depth + 1);
        }
    }

    /** @param ?list<int> $coords */
    private static function context(
        PHPFontBytes $gpos,
        PHPFontBytes $sub,
        PHPOpenTypeLayout $gdef,
        ?array $coords,
        int $flag,
        int $markSet,
        PHPShapedBuffer $buf,
        int &$pos,
        int $depth,
    ): bool {
        $fmt = $sub->u16(0);
        if ($fmt === 1 || $fmt === 2) {
            $covOff = $sub->u16(2);
            if (is_null($covOff) || $covOff >= $sub->length) {
                return false;
            }
            $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
            if ($ci < 0) {
                return false;
            }
            $classDef = null;
            $setIndex = $ci;
            if ($fmt === 2) {
                $cdOff = $sub->u16(4);
                $setCount = $sub->u16(6);
                if (is_null($cdOff) || $cdOff >= $sub->length || is_null($setCount)) {
                    return false;
                }
                $classDef = $sub->from($cdOff);
                $setIndex = PHPOpenTypeLayout::classDef($classDef, $buf->items[$pos]['glyph']);
            } else {
                $setCount = $sub->u16(4);
                if (is_null($setCount)) {
                    return false;
                }
            }
            $setOff = $setIndex >= $setCount ? null : $sub->u16(($fmt === 1 ? 6 : 8) + $setIndex * 2);
            if (is_null($setOff) || $setOff === 0 || $setOff >= $sub->length) {
                return false;
            }
            $set = $sub->from($setOff);
            $ruleCount = $set->u16(0);
            if (is_null($ruleCount)) {
                return false;
            }
            for ($r = 0; $r < $ruleCount; $r++) {
                $ruleOff = $set->u16(2 + $r * 2);
                if (is_null($ruleOff) || $ruleOff >= $set->length) {
                    continue;
                }
                $rule = $set->from($ruleOff);
                $inputCount = $rule->u16(0);
                $recordCount = $rule->u16(2);
                if (is_null($inputCount) || is_null($recordCount) || $inputCount === 0
                    || 4 + ($inputCount - 1) * 2 + $recordCount * 4 > $rule->length) {
                    continue;
                }
                $matched = $buf->input($gdef, $flag, $markSet, $pos, $fmt, $classDef, $rule, 4, $inputCount);
                if (! is_null($matched)) {
                    self::records($gpos, $gdef, $coords, $buf, $matched, $rule, 4 + ($inputCount - 1) * 2, $recordCount, $depth);
                    $pos = $matched[$inputCount - 1] + 1;

                    return true;
                }
            }

            return false;
        }
        if ($fmt === 3) {
            $inputCount = $sub->u16(2);
            $recordCount = $sub->u16(4);
            if (is_null($inputCount) || is_null($recordCount) || $inputCount === 0
                || 6 + $inputCount * 2 + $recordCount * 4 > $sub->length) {
                return false;
            }
            $matched = $buf->coverages($gdef, $flag, $markSet, $pos, $sub, 6, $inputCount);
            if (! is_null($matched)) {
                self::records($gpos, $gdef, $coords, $buf, $matched, $sub, 6 + $inputCount * 2, $recordCount, $depth);
                $pos = $matched[$inputCount - 1] + 1;

                return true;
            }
        }

        return false;
    }

    /** @param ?list<int> $coords */
    private static function chaining(
        PHPFontBytes $gpos,
        PHPFontBytes $sub,
        PHPOpenTypeLayout $gdef,
        ?array $coords,
        int $flag,
        int $markSet,
        PHPShapedBuffer $buf,
        int &$pos,
        int $depth,
    ): bool {
        $fmt = $sub->u16(0);
        if ($fmt === 1 || $fmt === 2) {
            $covOff = $sub->u16(2);
            if (is_null($covOff) || $covOff >= $sub->length) {
                return false;
            }
            $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
            if ($ci < 0) {
                return false;
            }
            $btClasses = $inClasses = $laClasses = null;
            $setIndex = $ci;
            if ($fmt === 2) {
                $btOff = $sub->u16(4);
                $inOff = $sub->u16(6);
                $laOff = $sub->u16(8);
                $setCount = $sub->u16(10);
                if (is_null($btOff) || is_null($inOff) || is_null($laOff) || is_null($setCount)) {
                    return false;
                }
                $btClasses = $btOff < $sub->length ? $sub->from($btOff) : null;
                $inClasses = $inOff < $sub->length ? $sub->from($inOff) : null;
                $laClasses = $laOff < $sub->length ? $sub->from($laOff) : null;
                $setIndex = PHPOpenTypeLayout::classDef($inClasses, $buf->items[$pos]['glyph']);
            } else {
                $setCount = $sub->u16(4);
                if (is_null($setCount)) {
                    return false;
                }
            }
            $setOff = $setIndex >= $setCount ? null : $sub->u16(($fmt === 1 ? 6 : 12) + $setIndex * 2);
            if (is_null($setOff) || $setOff === 0 || $setOff >= $sub->length) {
                return false;
            }
            $set = $sub->from($setOff);
            $ruleCount = $set->u16(0);
            if (is_null($ruleCount)) {
                return false;
            }
            for ($r = 0; $r < $ruleCount; $r++) {
                $ruleOff = $set->u16(2 + $r * 2);
                if (is_null($ruleOff) || $ruleOff >= $set->length) {
                    continue;
                }
                $rule = $set->from($ruleOff);
                $parts = PHPOpenTypeLayout::chainParts($rule, 0, false);
                if (is_null($parts)) {
                    continue;
                }
                [$btCount, $btAt, $inCount, $inAt, $laCount, $laAt, $recordCount, $recordsAt] = $parts;
                $matched = $buf->input($gdef, $flag, $markSet, $pos, $fmt, $inClasses, $rule, $inAt, $inCount);
                if (! is_null($matched)
                    && $buf->backtrack($gdef, $flag, $markSet, $pos, $sub, $btCount, $rule, $btAt, $fmt, $btClasses)
                    && $buf->lookahead($gdef, $flag, $markSet, $matched[$inCount - 1], $sub, $laCount, $rule, $laAt, $fmt, $laClasses)) {
                    self::records($gpos, $gdef, $coords, $buf, $matched, $rule, $recordsAt, $recordCount, $depth);
                    $pos = $matched[$inCount - 1] + 1;

                    return true;
                }
            }

            return false;
        }
        if ($fmt === 3) {
            $parts = PHPOpenTypeLayout::chainParts($sub, 2, true);
            if (is_null($parts)) {
                return false;
            }
            [$btCount, $btAt, $inCount, $inAt, $laCount, $laAt, $recordCount, $recordsAt] = $parts;
            $matched = $buf->coverages($gdef, $flag, $markSet, $pos, $sub, $inAt, $inCount);
            if (! is_null($matched)
                && $buf->backtrack($gdef, $flag, $markSet, $pos, $sub, $btCount, $sub, $btAt, 3, null)
                && $buf->lookahead($gdef, $flag, $markSet, $matched[$inCount - 1], $sub, $laCount, $sub, $laAt, 3, null)) {
                self::records($gpos, $gdef, $coords, $buf, $matched, $sub, $recordsAt, $recordCount, $depth);
                $pos = $matched[$inCount - 1] + 1;

                return true;
            }
        }

        return false;
    }
}
