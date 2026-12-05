<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * OpenType GPOS execution across all 9 lookup types (Single, Pair, Cursive, MarkToBase, MarkToLigature, MarkToMark,
 * Context, Chaining Context, Extension) plus cursive and mark attachment chain resolution, matching ext-letters' src/gpos.c.
 */
final class PHPGpos
{
    /**
     * @param list<int> $lookups
     * @param ?list<int> $coords
     */
    public static function apply(
        PHPFontBytes $gpos,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        array $lookups,
        ?array $coords,
    ): void {
        $llOff = $gpos->u16(8);
        if (is_null($llOff) || $llOff >= $gpos->length) {
            return;
        }
        $lookupList = $gpos->from($llOff);
        if (is_null($lookupList)) {
            return;
        }
        foreach ($lookups as $lookupIndex) {
            self::applyLookup($lookupList, $gdef, $buf, $lookupIndex, $coords, 0);
        }
    }

    public static function resolveAttachments(PHPShapedBuffer $buf): void
    {
        // Pass 1: cursive y-offset chaining (attachType === 2)
        for ($i = 0; $i < $buf->count; $i++) {
            if ($buf->attachType[$i] !== 2) {
                continue;
            }
            $chain = $buf->attachChain[$i];
            $target = $i + $chain;
            $depth = 0;
            while ($target >= 0 && $target < $buf->count && $depth < 16) {
                $buf->yOffsets[$i] = (int) $buf->yOffsets[$i] + (int) $buf->yOffsets[$target];
                if ($buf->attachType[$target] !== 2) {
                    break;
                }
                $target += $buf->attachChain[$target];
                $depth++;
            }
            $buf->attachType[$i] = 0;
        }

        // Pass 2: mark attachment chains (attachType === 1)
        for ($i = 0; $i < $buf->count; $i++) {
            if ($buf->attachType[$i] !== 1) {
                continue;
            }
            $base = $i + $buf->attachChain[$i];
            if ($base < 0 || $base >= $buf->count) {
                continue;
            }
            $x = (int) $buf->xOffsets[$i];
            $y = (int) $buf->yOffsets[$i];
            $cur = $i;
            $parent = $base;
            $depth = 0;
            while ($parent >= 0 && $parent < $buf->count && $depth < 16) {
                $x += (int) $buf->xOffsets[$parent];
                $y += (int) $buf->yOffsets[$parent];
                if ($parent < $cur) {
                    for ($k = $parent; $k < $cur; $k++) {
                        $x -= (int) $buf->xAdvances[$k];
                        $y -= (int) $buf->yAdvances[$k];
                    }
                } else {
                    for ($k = $cur; $k < $parent; $k++) {
                        $x += (int) $buf->xAdvances[$k];
                        $y += (int) $buf->yAdvances[$k];
                    }
                }
                if ($buf->attachType[$parent] !== 1) {
                    break;
                }
                $cur = $parent;
                $parent += $buf->attachChain[$parent];
                $depth++;
            }
            $buf->xOffsets[$i] = $x;
            $buf->yOffsets[$i] = $y;
        }
    }

    private static function nextMatch(
        PHPShapedBuffer $buf,
        PHPOpenTypeLayout $gdef,
        int $from,
        int $flag,
        int $mfs,
    ): int {
        for ($i = $from; $i < $buf->count; $i++) {
            if (! $gdef->skipGlyph((int) $buf->glyphs[$i], $flag, $mfs)) {
                return $i;
            }
        }

        return -1;
    }

    private static function prevMatch(
        PHPShapedBuffer $buf,
        PHPOpenTypeLayout $gdef,
        int $from,
        int $flag,
        int $mfs,
    ): int {
        for ($i = $from; $i >= 0; $i--) {
            if (! $gdef->skipGlyph((int) $buf->glyphs[$i], $flag, $mfs)) {
                return $i;
            }
        }

        return -1;
    }

    private static function valueRecordSize(int $fmt): int
    {
        $n = 0;
        for ($b = 0; $b < 8; $b++) {
            if (($fmt & (1 << $b)) !== 0) {
                $n += 2;
            }
        }

        return $n;
    }

    /**
     * @param ?list<int> $coords
     */
    private static function applyValueRecord(
        PHPFontBytes $parent,
        int $at,
        int $fmt,
        PHPOpenTypeLayout $gdef,
        ?array $coords,
        PHPShapedBuffer $buf,
        int $pos,
    ): void {
        if ($fmt === 0) {
            return;
        }
        $p = $at;
        if (($fmt & 0x0001) !== 0) {
            $buf->xOffsets[$pos] = (int) $buf->xOffsets[$pos] + ($parent->i16($p) ?? 0);
            $p += 2;
        }
        if (($fmt & 0x0002) !== 0) {
            $buf->yOffsets[$pos] = (int) $buf->yOffsets[$pos] + ($parent->i16($p) ?? 0);
            $p += 2;
        }
        if (($fmt & 0x0004) !== 0) {
            $buf->xAdvances[$pos] = (int) $buf->xAdvances[$pos] + ($parent->i16($p) ?? 0);
            $p += 2;
        }
        if (($fmt & 0x0008) !== 0) {
            $buf->yAdvances[$pos] = (int) $buf->yAdvances[$pos] + ($parent->i16($p) ?? 0);
            $p += 2;
        }
        if (($fmt & 0x0010) !== 0) {
            $off = $parent->u16($p) ?? 0;
            $buf->xOffsets[$pos] = (int) $buf->xOffsets[$pos] + $gdef->deviceDelta($parent, $off, $coords);
            $p += 2;
        }
        if (($fmt & 0x0020) !== 0) {
            $off = $parent->u16($p) ?? 0;
            $buf->yOffsets[$pos] = (int) $buf->yOffsets[$pos] + $gdef->deviceDelta($parent, $off, $coords);
            $p += 2;
        }
        if (($fmt & 0x0040) !== 0) {
            $off = $parent->u16($p) ?? 0;
            $buf->xAdvances[$pos] = (int) $buf->xAdvances[$pos] + $gdef->deviceDelta($parent, $off, $coords);
            $p += 2;
        }
        if (($fmt & 0x0080) !== 0) {
            $off = $parent->u16($p) ?? 0;
            $buf->yAdvances[$pos] = (int) $buf->yAdvances[$pos] + $gdef->deviceDelta($parent, $off, $coords);
        }
    }

    /**
     * @param ?list<int> $coords
     * @return ?array{int, int}
     */
    private static function readAnchor(PHPFontBytes $parent, int $offset, PHPOpenTypeLayout $gdef, ?array $coords): ?array
    {
        if ($offset === 0 || $offset + 6 > $parent->length) {
            return null;
        }
        $fmt = $parent->u16($offset);
        $x = $parent->i16($offset + 2);
        $y = $parent->i16($offset + 4);
        if (is_null($fmt) || is_null($x) || is_null($y)) {
            return null;
        }
        if ($fmt === 3 && $offset + 10 <= $parent->length) {
            $anchor = $parent->from($offset);
            if (! is_null($anchor)) {
                $xOff = $anchor->u16(6) ?? 0;
                $yOff = $anchor->u16(8) ?? 0;
                $x += $gdef->deviceDelta($anchor, $xOff, $coords);
                $y += $gdef->deviceDelta($anchor, $yOff, $coords);
            }
        }

        return [$x, $y];
    }

    private static function lookupHeader(PHPFontBytes $lookupList, int $index): ?array
    {
        $count = $lookupList->u16(0);
        if (is_null($count) || $index < 0 || $index >= $count) {
            return null;
        }
        $off = $lookupList->u16(2 + $index * 2);
        if (is_null($off) || $off >= $lookupList->length) {
            return null;
        }
        $lkp = $lookupList->from($off);
        if (is_null($lkp)) {
            return null;
        }
        $type = $lkp->u16(0);
        $flag = $lkp->u16(2);
        $subCount = $lkp->u16(4);
        if (is_null($type) || is_null($flag) || is_null($subCount)) {
            return null;
        }
        $mfs = 0;
        if (($flag & 0x0010) !== 0) {
            $mfs = $lkp->u16(6 + $subCount * 2) ?? 0;
        }

        return ['table' => $lkp, 'type' => $type, 'flag' => $flag, 'subCount' => $subCount, 'mfs' => $mfs];
    }

    /**
     * @param ?list<int> $coords
     */
    private static function applyLookup(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $lookupIndex,
        ?array $coords,
        int $depth,
    ): void {
        if ($depth > 8 || $buf->count === 0) {
            return;
        }
        $hdr = self::lookupHeader($lookupList, $lookupIndex);
        if (is_null($hdr)) {
            return;
        }
        $lkp = $hdr['table'];
        $type = $hdr['type'];
        $flag = $hdr['flag'];
        $subCount = $hdr['subCount'];
        $mfs = $hdr['mfs'];

        $i = 0;
        while ($i < $buf->count) {
            if ($gdef->skipGlyph((int) $buf->glyphs[$i], $flag, $mfs)) {
                $i++;
                continue;
            }
            $advance = 0;
            for ($s = 0; $s < $subCount; $s++) {
                $stOff = $lkp->u16(6 + $s * 2);
                if (is_null($stOff) || $stOff >= $lkp->length) {
                    continue;
                }
                $st = $lkp->from($stOff);
                if (is_null($st)) {
                    continue;
                }
                $advance = self::applySubtable($lookupList, $gdef, $buf, $type, $st, $i, $flag, $mfs, $coords, $depth);
                if ($advance > 0) {
                    break;
                }
            }
            $i += $advance > 0 ? $advance : 1;
        }
    }

    /**
     * @param ?list<int> $coords
     */
    private static function applyLookupAt(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $lookupIndex,
        int $pos,
        ?array $coords,
        int $depth,
    ): int {
        if ($depth > 8 || $pos < 0 || $pos >= $buf->count) {
            return 0;
        }
        $hdr = self::lookupHeader($lookupList, $lookupIndex);
        if (is_null($hdr)) {
            return 0;
        }
        $lkp = $hdr['table'];
        $type = $hdr['type'];
        $flag = $hdr['flag'];
        $subCount = $hdr['subCount'];
        $mfs = $hdr['mfs'];
        if ($gdef->skipGlyph((int) $buf->glyphs[$pos], $flag, $mfs)) {
            return 0;
        }
        for ($s = 0; $s < $subCount; $s++) {
            $stOff = $lkp->u16(6 + $s * 2);
            if (is_null($stOff) || $stOff >= $lkp->length) {
                continue;
            }
            $st = $lkp->from($stOff);
            if (is_null($st)) {
                continue;
            }
            $adv = self::applySubtable($lookupList, $gdef, $buf, $type, $st, $pos, $flag, $mfs, $coords, $depth);
            if ($adv > 0) {
                return $adv;
            }
        }

        return 0;
    }

    /**
     * @param ?list<int> $coords
     */
    private static function applySubtable(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $type,
        PHPFontBytes $st,
        int $pos,
        int $flag,
        int $mfs,
        ?array $coords,
        int $depth,
    ): int {
        if ($type === 9) {
            $fmt = $st->u16(0);
            $extType = $st->u16(2);
            $extOff = $st->u32(4);
            if ($fmt !== 1 || is_null($extType) || $extType === 9 || is_null($extOff) || $extOff >= $st->length) {
                return 0;
            }
            $inner = $st->from($extOff);

            return is_null($inner) ? 0 : self::applySubtable($lookupList, $gdef, $buf, $extType, $inner, $pos, $flag, $mfs, $coords, $depth);
        }

        return match ($type) {
            1 => self::single($st, $gdef, $buf, $pos, $coords),
            2 => self::pair($st, $gdef, $buf, $pos, $flag, $mfs, $coords),
            3 => self::cursive($st, $gdef, $buf, $pos, $flag, $mfs, $coords),
            4 => self::markToBase($st, $gdef, $buf, $pos, $coords),
            5 => self::markToLigature($st, $gdef, $buf, $pos, $coords),
            6 => self::markToMark($st, $gdef, $buf, $pos, $coords),
            7 => self::context($lookupList, $gdef, $buf, $st, $pos, $flag, $mfs, $coords, $depth),
            8 => self::chainingContext($lookupList, $gdef, $buf, $st, $pos, $flag, $mfs, $coords, $depth),
            default => 0,
        };
    }

    /** @param ?list<int> $coords */
    private static function single(PHPFontBytes $st, PHPOpenTypeLayout $gdef, PHPShapedBuffer $buf, int $pos, ?array $coords): int
    {
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        $vf = $st->u16(4);
        if (is_null($fmt) || is_null($covOff) || is_null($vf)) {
            return 0;
        }
        $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
        if ($ci < 0) {
            return 0;
        }
        $sz = self::valueRecordSize($vf);
        if ($fmt === 1) {
            if (6 + $sz > $st->length) {
                return 0;
            }
            self::applyValueRecord($st, 6, $vf, $gdef, $coords, $buf, $pos);

            return 1;
        }
        if ($fmt === 2) {
            $vc = $st->u16(6);
            if (is_null($vc) || $ci >= $vc || 8 + ($ci + 1) * $sz > $st->length) {
                return 0;
            }
            self::applyValueRecord($st, 8 + $ci * $sz, $vf, $gdef, $coords, $buf, $pos);

            return 1;
        }

        return 0;
    }

    /** @param ?list<int> $coords */
    private static function pair(
        PHPFontBytes $st,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $pos,
        int $flag,
        int $mfs,
        ?array $coords,
    ): int {
        $nxt = self::nextMatch($buf, $gdef, $pos + 1, $flag, $mfs);
        if ($nxt < 0) {
            return 0;
        }
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        $vf1 = $st->u16(4);
        $vf2 = $st->u16(6);
        if (is_null($fmt) || is_null($covOff) || is_null($vf1) || is_null($vf2)) {
            return 0;
        }
        $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
        if ($ci < 0) {
            return 0;
        }
        $sz1 = self::valueRecordSize($vf1);
        $sz2 = self::valueRecordSize($vf2);
        $g2 = (int) $buf->glyphs[$nxt];

        if ($fmt === 1) {
            $psCount = $st->u16(8);
            if (is_null($psCount) || $ci >= $psCount) {
                return 0;
            }
            $psOff = $st->u16(10 + $ci * 2);
            $ps = (! is_null($psOff) && $psOff < $st->length) ? $st->from($psOff) : null;
            $pvCount = is_null($ps) ? null : $ps->u16(0);
            if (is_null($ps) || is_null($pvCount)) {
                return 0;
            }
            $recSz = 2 + $sz1 + $sz2;
            if (2 + $pvCount * $recSz > $ps->length) {
                return 0;
            }
            $lo = 0;
            $hi = $pvCount;
            while ($lo < $hi) {
                $mid = $lo + intdiv($hi - $lo, 2);
                $at = 2 + $mid * $recSz;
                $second = $ps->u16($at);
                if ($g2 < $second) {
                    $hi = $mid;
                } elseif ($g2 > $second) {
                    $lo = $mid + 1;
                } else {
                    self::applyValueRecord($ps, $at + 2, $vf1, $gdef, $coords, $buf, $pos);
                    self::applyValueRecord($ps, $at + 2 + $sz1, $vf2, $gdef, $coords, $buf, $nxt);

                    return $vf2 !== 0 ? ($nxt - $pos + 1) : 1;
                }
            }

            return 0;
        }

        if ($fmt === 2) {
            $cd1Off = $st->u16(8);
            $cd2Off = $st->u16(10);
            $c1Count = $st->u16(12);
            $c2Count = $st->u16(14);
            if (is_null($cd1Off) || is_null($cd2Off) || is_null($c1Count) || is_null($c2Count)) {
                return 0;
            }
            $c1 = PHPOpenTypeLayout::classDef($st->from($cd1Off), (int) $buf->glyphs[$pos]);
            $c2 = PHPOpenTypeLayout::classDef($st->from($cd2Off), $g2);
            if ($c1 >= $c1Count || $c2 >= $c2Count) {
                return 0;
            }
            $recSz = $sz1 + $sz2;
            $at = 16 + ($c1 * $c2Count + $c2) * $recSz;
            if ($at + $recSz > $st->length) {
                return 0;
            }
            self::applyValueRecord($st, $at, $vf1, $gdef, $coords, $buf, $pos);
            self::applyValueRecord($st, $at + $sz1, $vf2, $gdef, $coords, $buf, $nxt);

            return $vf2 !== 0 ? ($nxt - $pos + 1) : 1;
        }

        return 0;
    }

    /** @param ?list<int> $coords */
    private static function cursive(
        PHPFontBytes $st,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $pos,
        int $flag,
        int $mfs,
        ?array $coords,
    ): int {
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        $count = $st->u16(4);
        if ($fmt !== 1 || is_null($covOff) || is_null($count)) {
            return 0;
        }
        $cov = $st->from($covOff);
        $ci1 = PHPOpenTypeLayout::coverage($cov, (int) $buf->glyphs[$pos]);
        if ($ci1 < 0 || $ci1 >= $count) {
            return 0;
        }
        $nxt = self::nextMatch($buf, $gdef, $pos + 1, $flag, $mfs);
        if ($nxt < 0) {
            return 0;
        }
        $ci2 = PHPOpenTypeLayout::coverage($cov, (int) $buf->glyphs[$nxt]);
        if ($ci2 < 0 || $ci2 >= $count) {
            return 0;
        }
        $exitOff = $st->u16(6 + $ci1 * 4 + 2);
        $entryOff = $st->u16(6 + $ci2 * 4);
        if (is_null($exitOff) || $exitOff === 0 || is_null($entryOff) || $entryOff === 0) {
            return 0;
        }
        $exit = self::readAnchor($st, $exitOff, $gdef, $coords);
        $entry = self::readAnchor($st, $entryOff, $gdef, $coords);
        if (is_null($exit) || is_null($entry)) {
            return 0;
        }
        $rtlFlag = ($flag & 0x0001) !== 0;
        if ($rtlFlag) {
            $buf->xAdvances[$pos] = $exit[0];
            $buf->yOffsets[$pos] = $entry[1] - $exit[1];
            $buf->attachType[$pos] = 2;
            $buf->attachChain[$pos] = $nxt - $pos;
        } else {
            $buf->xAdvances[$pos] = $exit[0] - $entry[0];
            $buf->yOffsets[$nxt] = $exit[1] - $entry[1];
            $buf->attachType[$nxt] = 2;
            $buf->attachChain[$nxt] = $pos - $nxt;
        }

        return 1;
    }

    /** @param ?list<int> $coords */
    private static function markToBase(
        PHPFontBytes $st,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $pos,
        ?array $coords,
    ): int {
        $fmt = $st->u16(0);
        $markCovOff = $st->u16(2);
        $baseCovOff = $st->u16(4);
        $classCount = $st->u16(6);
        $markArrOff = $st->u16(8);
        $baseArrOff = $st->u16(10);
        if ($fmt !== 1 || is_null($markCovOff) || is_null($baseCovOff) || is_null($classCount) || is_null($markArrOff) || is_null($baseArrOff)) {
            return 0;
        }
        $mi = PHPOpenTypeLayout::coverage($st->from($markCovOff), (int) $buf->glyphs[$pos]);
        if ($mi < 0) {
            return 0;
        }
        $base = -1;
        for ($b = $pos - 1; $b >= 0; $b--) {
            if ($gdef->glyphClass((int) $buf->glyphs[$b]) !== 3) {
                $base = $b;
                break;
            }
        }
        if ($base < 0) {
            return 0;
        }
        $bi = PHPOpenTypeLayout::coverage($st->from($baseCovOff), (int) $buf->glyphs[$base]);
        if ($bi < 0) {
            return 0;
        }
        $markArr = $st->from($markArrOff);
        $baseArr = $st->from($baseArrOff);
        $markCount = is_null($markArr) ? null : $markArr->u16(0);
        $baseCount = is_null($baseArr) ? null : $baseArr->u16(0);
        if (is_null($markArr) || is_null($baseArr) || is_null($markCount) || is_null($baseCount) || $mi >= $markCount || $bi >= $baseCount) {
            return 0;
        }
        $mClass = $markArr->u16(2 + $mi * 4);
        $mAnchorOff = $markArr->u16(2 + $mi * 4 + 2);
        if (is_null($mClass) || is_null($mAnchorOff) || $mClass >= $classCount) {
            return 0;
        }
        $bAnchorOff = $baseArr->u16(2 + ($bi * $classCount + $mClass) * 2);
        if (is_null($bAnchorOff) || $bAnchorOff === 0) {
            return 0;
        }
        $mAnchor = self::readAnchor($markArr, $mAnchorOff, $gdef, $coords);
        $bAnchor = self::readAnchor($baseArr, $bAnchorOff, $gdef, $coords);
        if (is_null($mAnchor) || is_null($bAnchor)) {
            return 0;
        }
        $buf->xOffsets[$pos] = $bAnchor[0] - $mAnchor[0];
        $buf->yOffsets[$pos] = $bAnchor[1] - $mAnchor[1];
        $buf->attachType[$pos] = 1;
        $buf->attachChain[$pos] = $base - $pos;

        return 1;
    }

    /** @param ?list<int> $coords */
    private static function markToLigature(
        PHPFontBytes $st,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $pos,
        ?array $coords,
    ): int {
        $fmt = $st->u16(0);
        $markCovOff = $st->u16(2);
        $ligCovOff = $st->u16(4);
        $classCount = $st->u16(6);
        $markArrOff = $st->u16(8);
        $ligArrOff = $st->u16(10);
        if ($fmt !== 1 || is_null($markCovOff) || is_null($ligCovOff) || is_null($classCount) || is_null($markArrOff) || is_null($ligArrOff)) {
            return 0;
        }
        $mi = PHPOpenTypeLayout::coverage($st->from($markCovOff), (int) $buf->glyphs[$pos]);
        if ($mi < 0) {
            return 0;
        }
        $base = -1;
        for ($b = $pos - 1; $b >= 0; $b--) {
            if ($gdef->glyphClass((int) $buf->glyphs[$b]) !== 3) {
                $base = $b;
                break;
            }
        }
        if ($base < 0) {
            return 0;
        }
        $li = PHPOpenTypeLayout::coverage($st->from($ligCovOff), (int) $buf->glyphs[$base]);
        if ($li < 0) {
            return 0;
        }
        $markArr = $st->from($markArrOff);
        $ligArr = $st->from($ligArrOff);
        $markCount = is_null($markArr) ? null : $markArr->u16(0);
        $ligCount = is_null($ligArr) ? null : $ligArr->u16(0);
        if (is_null($markArr) || is_null($ligArr) || is_null($markCount) || is_null($ligCount) || $mi >= $markCount || $li >= $ligCount) {
            return 0;
        }
        $mClass = $markArr->u16(2 + $mi * 4);
        $mAnchorOff = $markArr->u16(2 + $mi * 4 + 2);
        if (is_null($mClass) || is_null($mAnchorOff) || $mClass >= $classCount) {
            return 0;
        }
        $laOff = $ligArr->u16(2 + $li * 2);
        $la = (! is_null($laOff) && $laOff < $ligArr->length) ? $ligArr->from($laOff) : null;
        $compCount = is_null($la) ? null : $la->u16(0);
        if (is_null($la) || is_null($compCount) || $compCount === 0) {
            return 0;
        }
        $compIdx = $compCount - 1;
        if ($buf->ligId[$pos] !== 0 && $buf->ligId[$pos] === $buf->ligId[$base] && $buf->ligComp[$pos] > 0) {
            $compIdx = min($buf->ligComp[$pos] - 1, $compCount - 1);
        }
        $lAnchorOff = $la->u16(2 + ($compIdx * $classCount + $mClass) * 2);
        if (is_null($lAnchorOff) || $lAnchorOff === 0) {
            return 0;
        }
        $mAnchor = self::readAnchor($markArr, $mAnchorOff, $gdef, $coords);
        $lAnchor = self::readAnchor($la, $lAnchorOff, $gdef, $coords);
        if (is_null($mAnchor) || is_null($lAnchor)) {
            return 0;
        }
        $buf->xOffsets[$pos] = $lAnchor[0] - $mAnchor[0];
        $buf->yOffsets[$pos] = $lAnchor[1] - $mAnchor[1];
        $buf->attachType[$pos] = 1;
        $buf->attachChain[$pos] = $base - $pos;

        return 1;
    }

    /** @param ?list<int> $coords */
    private static function markToMark(
        PHPFontBytes $st,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $pos,
        ?array $coords,
    ): int {
        $fmt = $st->u16(0);
        $m1CovOff = $st->u16(2);
        $m2CovOff = $st->u16(4);
        $classCount = $st->u16(6);
        $m1ArrOff = $st->u16(8);
        $m2ArrOff = $st->u16(10);
        if ($fmt !== 1 || is_null($m1CovOff) || is_null($m2CovOff) || is_null($classCount) || is_null($m1ArrOff) || is_null($m2ArrOff)) {
            return 0;
        }
        $m1i = PHPOpenTypeLayout::coverage($st->from($m1CovOff), (int) $buf->glyphs[$pos]);
        if ($m1i < 0 || $pos === 0) {
            return 0;
        }
        $prev = $pos - 1;
        if ($gdef->glyphClass((int) $buf->glyphs[$prev]) !== 3) {
            return 0;
        }
        $m2i = PHPOpenTypeLayout::coverage($st->from($m2CovOff), (int) $buf->glyphs[$prev]);
        if ($m2i < 0) {
            return 0;
        }
        $m1Arr = $st->from($m1ArrOff);
        $m2Arr = $st->from($m2ArrOff);
        $m1Count = is_null($m1Arr) ? null : $m1Arr->u16(0);
        $m2Count = is_null($m2Arr) ? null : $m2Arr->u16(0);
        if (is_null($m1Arr) || is_null($m2Arr) || is_null($m1Count) || is_null($m2Count) || $m1i >= $m1Count || $m2i >= $m2Count) {
            return 0;
        }
        $mClass = $m1Arr->u16(2 + $m1i * 4);
        $m1AnchorOff = $m1Arr->u16(2 + $m1i * 4 + 2);
        if (is_null($mClass) || is_null($m1AnchorOff) || $mClass >= $classCount) {
            return 0;
        }
        $m2AnchorOff = $m2Arr->u16(2 + ($m2i * $classCount + $mClass) * 2);
        if (is_null($m2AnchorOff) || $m2AnchorOff === 0) {
            return 0;
        }
        $m1Anchor = self::readAnchor($m1Arr, $m1AnchorOff, $gdef, $coords);
        $m2Anchor = self::readAnchor($m2Arr, $m2AnchorOff, $gdef, $coords);
        if (is_null($m1Anchor) || is_null($m2Anchor)) {
            return 0;
        }
        $buf->xOffsets[$pos] = $m2Anchor[0] - $m1Anchor[0];
        $buf->yOffsets[$pos] = $m2Anchor[1] - $m1Anchor[1];
        $buf->attachType[$pos] = 1;
        $buf->attachChain[$pos] = $prev - $pos;

        return 1;
    }

    /**
     * @param list<int> $positions
     * @param ?list<int> $coords
     */
    private static function applySeqLookups(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        array $positions,
        PHPFontBytes $records,
        int $recordCount,
        ?array $coords,
        int $depth,
    ): void {
        for ($r = 0; $r < $recordCount; $r++) {
            $seqIdx = $records->u16($r * 4);
            $lkpIdx = $records->u16($r * 4 + 2);
            if (is_null($seqIdx) || is_null($lkpIdx) || $seqIdx >= count($positions)) {
                continue;
            }
            self::applyLookupAt($lookupList, $gdef, $buf, $lkpIdx, $positions[$seqIdx], $coords, $depth + 1);
        }
    }

    /** @param ?list<int> $coords */
    private static function context(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        PHPFontBytes $st,
        int $pos,
        int $flag,
        int $mfs,
        ?array $coords,
        int $depth,
    ): int {
        $fmt = $st->u16(0);
        if ($fmt === 1) {
            $covOff = $st->u16(2);
            $setCount = $st->u16(4);
            if (is_null($covOff) || is_null($setCount)) {
                return 0;
            }
            $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
            if ($ci < 0 || $ci >= $setCount) {
                return 0;
            }
            $setOff = $st->u16(6 + $ci * 2);
            $set = (! is_null($setOff) && $setOff < $st->length) ? $st->from($setOff) : null;
            $ruleCount = is_null($set) ? null : $set->u16(0);
            if (is_null($set) || is_null($ruleCount)) {
                return 0;
            }
            for ($r = 0; $r < $ruleCount; $r++) {
                $rOff = $set->u16(2 + $r * 2);
                $rule = (! is_null($rOff) && $rOff < $set->length) ? $set->from($rOff) : null;
                $gc = is_null($rule) ? null : $rule->u16(0);
                $sc = is_null($rule) ? null : $rule->u16(2);
                if (is_null($rule) || is_null($gc) || is_null($sc) || $gc < 1) {
                    continue;
                }
                $positions = [$pos];
                $cur = $pos;
                $ok = true;
                for ($k = 1; $k < $gc; $k++) {
                    $want = $rule->u16(4 + ($k - 1) * 2);
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0 || (int) $buf->glyphs[$cur] !== $want) {
                        $ok = false;
                        break;
                    }
                    $positions[] = $cur;
                }
                if (! $ok) {
                    continue;
                }
                $recs = $rule->from(4 + ($gc - 1) * 2);
                if (! is_null($recs)) {
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $coords, $depth);
                }

                return 1;
            }

            return 0;
        }
        if ($fmt === 2) {
            $covOff = $st->u16(2);
            $cdOff = $st->u16(4);
            $setCount = $st->u16(6);
            if (is_null($covOff) || is_null($cdOff) || is_null($setCount)) {
                return 0;
            }
            if (PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]) < 0) {
                return 0;
            }
            $cdef = $st->from($cdOff);
            $cls = PHPOpenTypeLayout::classDef($cdef, (int) $buf->glyphs[$pos]);
            if ($cls >= $setCount) {
                return 0;
            }
            $setOff = $st->u16(8 + $cls * 2);
            if (is_null($setOff) || $setOff === 0 || $setOff >= $st->length) {
                return 0;
            }
            $set = $st->from($setOff);
            $ruleCount = is_null($set) ? null : $set->u16(0);
            if (is_null($set) || is_null($ruleCount)) {
                return 0;
            }
            for ($r = 0; $r < $ruleCount; $r++) {
                $rOff = $set->u16(2 + $r * 2);
                $rule = (! is_null($rOff) && $rOff < $set->length) ? $set->from($rOff) : null;
                $gc = is_null($rule) ? null : $rule->u16(0);
                $sc = is_null($rule) ? null : $rule->u16(2);
                if (is_null($rule) || is_null($gc) || is_null($sc) || $gc < 1) {
                    continue;
                }
                $positions = [$pos];
                $cur = $pos;
                $ok = true;
                for ($k = 1; $k < $gc; $k++) {
                    $want = $rule->u16(4 + ($k - 1) * 2);
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0 || PHPOpenTypeLayout::classDef($cdef, (int) $buf->glyphs[$cur]) !== $want) {
                        $ok = false;
                        break;
                    }
                    $positions[] = $cur;
                }
                if (! $ok) {
                    continue;
                }
                $recs = $rule->from(4 + ($gc - 1) * 2);
                if (! is_null($recs)) {
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $coords, $depth);
                }

                return 1;
            }

            return 0;
        }
        if ($fmt === 3) {
            $gc = $st->u16(2);
            $sc = $st->u16(4);
            if (is_null($gc) || is_null($sc) || $gc < 1) {
                return 0;
            }
            $positions = [];
            $cur = $pos;
            for ($k = 0; $k < $gc; $k++) {
                if ($k > 0) {
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0) {
                        return 0;
                    }
                }
                $cOff = $st->u16(6 + $k * 2);
                if (is_null($cOff) || PHPOpenTypeLayout::coverage($st->from($cOff), (int) $buf->glyphs[$cur]) < 0) {
                    return 0;
                }
                $positions[] = $cur;
            }
            $recs = $st->from(6 + $gc * 2);
            if (! is_null($recs)) {
                self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $coords, $depth);
            }

            return 1;
        }

        return 0;
    }

    /** @param ?list<int> $coords */
    private static function chainingContext(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        PHPFontBytes $st,
        int $pos,
        int $flag,
        int $mfs,
        ?array $coords,
        int $depth,
    ): int {
        $fmt = $st->u16(0);
        if ($fmt === 1) {
            $covOff = $st->u16(2);
            $setCount = $st->u16(4);
            if (is_null($covOff) || is_null($setCount)) {
                return 0;
            }
            $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
            if ($ci < 0 || $ci >= $setCount) {
                return 0;
            }
            $setOff = $st->u16(6 + $ci * 2);
            $set = (! is_null($setOff) && $setOff < $st->length) ? $st->from($setOff) : null;
            $ruleCount = is_null($set) ? null : $set->u16(0);
            if (is_null($set) || is_null($ruleCount)) {
                return 0;
            }
            for ($r = 0; $r < $ruleCount; $r++) {
                $rOff = $set->u16(2 + $r * 2);
                $rule = (! is_null($rOff) && $rOff < $set->length) ? $set->from($rOff) : null;
                if (is_null($rule)) {
                    continue;
                }
                $at = 0;
                $bc = $rule->u16($at);
                if (is_null($bc)) {
                    continue;
                }
                $at += 2;
                $cur = $pos;
                $ok = true;
                for ($k = 0; $k < $bc; $k++) {
                    $want = $rule->u16($at + $k * 2);
                    $cur = self::prevMatch($buf, $gdef, $cur - 1, $flag, $mfs);
                    if ($cur < 0 || (int) $buf->glyphs[$cur] !== $want) {
                        $ok = false;
                        break;
                    }
                }
                if (! $ok) {
                    continue;
                }
                $at += $bc * 2;
                $ic = $rule->u16($at);
                if (is_null($ic) || $ic < 1) {
                    continue;
                }
                $at += 2;
                $positions = [$pos];
                $cur = $pos;
                for ($k = 1; $k < $ic; $k++) {
                    $want = $rule->u16($at + ($k - 1) * 2);
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0 || (int) $buf->glyphs[$cur] !== $want) {
                        $ok = false;
                        break;
                    }
                    $positions[] = $cur;
                }
                if (! $ok) {
                    continue;
                }
                $at += ($ic - 1) * 2;
                $lc = $rule->u16($at);
                if (is_null($lc)) {
                    continue;
                }
                $at += 2;
                for ($k = 0; $k < $lc; $k++) {
                    $want = $rule->u16($at + $k * 2);
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0 || (int) $buf->glyphs[$cur] !== $want) {
                        $ok = false;
                        break;
                    }
                }
                if (! $ok) {
                    continue;
                }
                $at += $lc * 2;
                $sc = $rule->u16($at);
                $recs = $rule->from($at + 2);
                if (! is_null($sc) && ! is_null($recs)) {
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $coords, $depth);
                }

                return 1;
            }

            return 0;
        }
        if ($fmt === 2) {
            $covOff = $st->u16(2);
            $bcdOff = $st->u16(4);
            $icdOff = $st->u16(6);
            $lcdOff = $st->u16(8);
            $setCount = $st->u16(10);
            if (is_null($covOff) || is_null($bcdOff) || is_null($icdOff) || is_null($lcdOff) || is_null($setCount)) {
                return 0;
            }
            if (PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]) < 0) {
                return 0;
            }
            $bcd = $bcdOff !== 0 ? $st->from($bcdOff) : null;
            $icd = $icdOff !== 0 ? $st->from($icdOff) : null;
            $lcd = $lcdOff !== 0 ? $st->from($lcdOff) : null;
            $cls = PHPOpenTypeLayout::classDef($icd, (int) $buf->glyphs[$pos]);
            if ($cls >= $setCount) {
                return 0;
            }
            $setOff = $st->u16(12 + $cls * 2);
            if (is_null($setOff) || $setOff === 0 || $setOff >= $st->length) {
                return 0;
            }
            $set = $st->from($setOff);
            $ruleCount = is_null($set) ? null : $set->u16(0);
            if (is_null($set) || is_null($ruleCount)) {
                return 0;
            }
            for ($r = 0; $r < $ruleCount; $r++) {
                $rOff = $set->u16(2 + $r * 2);
                $rule = (! is_null($rOff) && $rOff < $set->length) ? $set->from($rOff) : null;
                if (is_null($rule)) {
                    continue;
                }
                $at = 0;
                $bc = $rule->u16($at);
                if (is_null($bc)) {
                    continue;
                }
                $at += 2;
                $cur = $pos;
                $ok = true;
                for ($k = 0; $k < $bc; $k++) {
                    $want = $rule->u16($at + $k * 2);
                    $cur = self::prevMatch($buf, $gdef, $cur - 1, $flag, $mfs);
                    if ($cur < 0 || PHPOpenTypeLayout::classDef($bcd, (int) $buf->glyphs[$cur]) !== $want) {
                        $ok = false;
                        break;
                    }
                }
                if (! $ok) {
                    continue;
                }
                $at += $bc * 2;
                $ic = $rule->u16($at);
                if (is_null($ic) || $ic < 1) {
                    continue;
                }
                $at += 2;
                $positions = [$pos];
                $cur = $pos;
                for ($k = 1; $k < $ic; $k++) {
                    $want = $rule->u16($at + ($k - 1) * 2);
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0 || PHPOpenTypeLayout::classDef($icd, (int) $buf->glyphs[$cur]) !== $want) {
                        $ok = false;
                        break;
                    }
                    $positions[] = $cur;
                }
                if (! $ok) {
                    continue;
                }
                $at += ($ic - 1) * 2;
                $lc = $rule->u16($at);
                if (is_null($lc)) {
                    continue;
                }
                $at += 2;
                for ($k = 0; $k < $lc; $k++) {
                    $want = $rule->u16($at + $k * 2);
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0 || PHPOpenTypeLayout::classDef($lcd, (int) $buf->glyphs[$cur]) !== $want) {
                        $ok = false;
                        break;
                    }
                }
                if (! $ok) {
                    continue;
                }
                $at += $lc * 2;
                $sc = $rule->u16($at);
                $recs = $rule->from($at + 2);
                if (! is_null($sc) && ! is_null($recs)) {
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $coords, $depth);
                }

                return 1;
            }

            return 0;
        }
        if ($fmt === 3) {
            $at = 2;
            $bc = $st->u16($at);
            if (is_null($bc)) {
                return 0;
            }
            $at += 2;
            $cur = $pos;
            for ($k = 0; $k < $bc; $k++) {
                $cOff = $st->u16($at + $k * 2);
                $cur = self::prevMatch($buf, $gdef, $cur - 1, $flag, $mfs);
                if ($cur < 0 || is_null($cOff) || PHPOpenTypeLayout::coverage($st->from($cOff), (int) $buf->glyphs[$cur]) < 0) {
                    return 0;
                }
            }
            $at += $bc * 2;
            $ic = $st->u16($at);
            if (is_null($ic) || $ic < 1) {
                return 0;
            }
            $at += 2;
            $positions = [];
            $cur = $pos;
            for ($k = 0; $k < $ic; $k++) {
                if ($k > 0) {
                    $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($cur < 0) {
                        return 0;
                    }
                }
                $cOff = $st->u16($at + $k * 2);
                if (is_null($cOff) || PHPOpenTypeLayout::coverage($st->from($cOff), (int) $buf->glyphs[$cur]) < 0) {
                    return 0;
                }
                $positions[] = $cur;
            }
            $at += $ic * 2;
            $lc = $st->u16($at);
            if (is_null($lc)) {
                return 0;
            }
            $at += 2;
            for ($k = 0; $k < $lc; $k++) {
                $cOff = $st->u16($at + $k * 2);
                $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                if ($cur < 0 || is_null($cOff) || PHPOpenTypeLayout::coverage($st->from($cOff), (int) $buf->glyphs[$cur]) < 0) {
                    return 0;
                }
            }
            $at += $lc * 2;
            $sc = $st->u16($at);
            $recs = $st->from($at + 2);
            if (! is_null($sc) && ! is_null($recs)) {
                self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $coords, $depth);
            }

            return 1;
        }

        return 0;
    }
}
