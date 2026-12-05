<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * OpenType GSUB execution across all 8 lookup types (Single, Multiple, Alternate, Ligature, Context, Chaining Context,
 * Extension, Reverse Chaining Single), matching ext-letters' src/gsub.c.
 */
final class PHPGsub
{
    /**
     * @param list<int> $lookups
     */
    public static function apply(PHPFontBytes $gsub, PHPOpenTypeLayout $gdef, PHPShapedBuffer $buf, array $lookups): void
    {
        $llOff = $gsub->u16(8);
        if (is_null($llOff) || $llOff >= $gsub->length) {
            return;
        }
        $lookupList = $gsub->from($llOff);
        if (is_null($lookupList)) {
            return;
        }

        foreach ($lookups as $lookupIndex) {
            self::applyLookup($lookupList, $gdef, $buf, $lookupIndex, 0);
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

    private static function applyLookup(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $lookupIndex,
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

        if ($type === 8) {
            for ($i = $buf->count - 1; $i >= 0; $i--) {
                if ($gdef->skipGlyph((int) $buf->glyphs[$i], $flag, $mfs)) {
                    continue;
                }
                for ($s = 0; $s < $subCount; $s++) {
                    $stOff = $lkp->u16(6 + $s * 2);
                    if (is_null($stOff) || $stOff >= $lkp->length) {
                        continue;
                    }
                    $st = $lkp->from($stOff);
                    if (! is_null($st) && self::reverseChainSingle($st, $gdef, $buf, $i, $flag, $mfs)) {
                        break;
                    }
                }
            }

            return;
        }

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
                $advance = self::applySubtable($lookupList, $gdef, $buf, $type, $st, $i, $flag, $mfs, $depth);
                if ($advance > 0) {
                    break;
                }
            }
            $i += $advance > 0 ? $advance : 1;
        }
    }

    private static function applyLookupAt(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $lookupIndex,
        int $pos,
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
            if ($type === 8) {
                if (self::reverseChainSingle($st, $gdef, $buf, $pos, $flag, $mfs)) {
                    return 1;
                }
            } else {
                $adv = self::applySubtable($lookupList, $gdef, $buf, $type, $st, $pos, $flag, $mfs, $depth);
                if ($adv > 0) {
                    return $adv;
                }
            }
        }

        return 0;
    }

    private static function applySubtable(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $type,
        PHPFontBytes $st,
        int $pos,
        int $flag,
        int $mfs,
        int $depth,
    ): int {
        if ($type === 7) {
            $fmt = $st->u16(0);
            $extType = $st->u16(2);
            $extOff = $st->u32(4);
            if ($fmt !== 1 || is_null($extType) || $extType === 7 || is_null($extOff) || $extOff >= $st->length) {
                return 0;
            }
            $inner = $st->from($extOff);
            if (is_null($inner)) {
                return 0;
            }
            if ($extType === 8) {
                return self::reverseChainSingle($inner, $gdef, $buf, $pos, $flag, $mfs) ? 1 : 0;
            }

            return self::applySubtable($lookupList, $gdef, $buf, $extType, $inner, $pos, $flag, $mfs, $depth);
        }

        return match ($type) {
            1 => self::single($st, $buf, $pos),
            2 => self::multiple($st, $buf, $pos),
            3 => self::alternate($st, $buf, $pos),
            4 => self::ligature($st, $gdef, $buf, $pos, $flag, $mfs),
            5 => self::context($lookupList, $gdef, $buf, $st, $pos, $flag, $mfs, $depth),
            6 => self::chainingContext($lookupList, $gdef, $buf, $st, $pos, $flag, $mfs, $depth),
            default => 0,
        };
    }

    private static function single(PHPFontBytes $st, PHPShapedBuffer $buf, int $pos): int
    {
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        if (is_null($fmt) || is_null($covOff) || $covOff >= $st->length) {
            return 0;
        }
        $g = (int) $buf->glyphs[$pos];
        $ci = PHPOpenTypeLayout::coverage($st->from($covOff), $g);
        if ($ci < 0) {
            return 0;
        }
        if ($fmt === 1) {
            $delta = $st->i16(4);
            if (is_null($delta)) {
                return 0;
            }
            $buf->glyphs[$pos] = ($g + $delta) & 0xFFFF;

            return 1;
        }
        if ($fmt === 2) {
            $count = $st->u16(4);
            if (is_null($count) || $ci >= $count) {
                return 0;
            }
            $sub = $st->u16(6 + $ci * 2);
            if (is_null($sub)) {
                return 0;
            }
            $buf->glyphs[$pos] = $sub;

            return 1;
        }

        return 0;
    }

    private static function multiple(PHPFontBytes $st, PHPShapedBuffer $buf, int $pos): int
    {
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        $count = $st->u16(4);
        if ($fmt !== 1 || is_null($covOff) || is_null($count) || $covOff >= $st->length) {
            return 0;
        }
        $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
        if ($ci < 0 || $ci >= $count) {
            return 0;
        }
        $seqOff = $st->u16(6 + $ci * 2);
        if (is_null($seqOff) || $seqOff >= $st->length) {
            return 0;
        }
        $seq = $st->from($seqOff);
        $gc = is_null($seq) ? null : $seq->u16(0);
        if (is_null($seq) || is_null($gc) || $gc === 0 || 2 + $gc * 2 > $seq->length) {
            return 0;
        }
        $glyphs = [];
        for ($k = 0; $k < $gc; $k++) {
            $glyphs[] = $seq->u16(2 + $k * 2) ?? 0;
        }
        $buf->replace($pos, $glyphs);

        return $gc;
    }

    private static function alternate(PHPFontBytes $st, PHPShapedBuffer $buf, int $pos): int
    {
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        $count = $st->u16(4);
        if ($fmt !== 1 || is_null($covOff) || is_null($count) || $covOff >= $st->length) {
            return 0;
        }
        $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
        if ($ci < 0 || $ci >= $count) {
            return 0;
        }
        $setOff = $st->u16(6 + $ci * 2);
        if (is_null($setOff) || $setOff >= $st->length) {
            return 0;
        }
        $set = $st->from($setOff);
        $gc = is_null($set) ? null : $set->u16(0);
        if (is_null($set) || is_null($gc) || $gc === 0) {
            return 0;
        }
        $alt = $set->u16(2);
        if (is_null($alt)) {
            return 0;
        }
        $buf->glyphs[$pos] = $alt;

        return 1;
    }

    private static function ligature(
        PHPFontBytes $st,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $pos,
        int $flag,
        int $mfs,
    ): int {
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        $setCount = $st->u16(4);
        if ($fmt !== 1 || is_null($covOff) || is_null($setCount) || $covOff >= $st->length) {
            return 0;
        }
        $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
        if ($ci < 0 || $ci >= $setCount) {
            return 0;
        }
        $setOff = $st->u16(6 + $ci * 2);
        if (is_null($setOff) || $setOff >= $st->length) {
            return 0;
        }
        $ligSet = $st->from($setOff);
        $ligCount = is_null($ligSet) ? null : $ligSet->u16(0);
        if (is_null($ligSet) || is_null($ligCount)) {
            return 0;
        }

        for ($l = 0; $l < $ligCount; $l++) {
            $ligOff = $ligSet->u16(2 + $l * 2);
            if (is_null($ligOff) || $ligOff >= $ligSet->length) {
                continue;
            }
            $lig = $ligSet->from($ligOff);
            $ligGlyph = is_null($lig) ? null : $lig->u16(0);
            $compCount = is_null($lig) ? null : $lig->u16(2);
            if (is_null($lig) || is_null($ligGlyph) || is_null($compCount) || $compCount < 1) {
                continue;
            }
            if (4 + ($compCount - 1) * 2 > $lig->length) {
                continue;
            }
            $matched = [$pos];
            $cur = $pos;
            $ok = true;
            for ($c = 1; $c < $compCount; $c++) {
                $want = $lig->u16(4 + ($c - 1) * 2);
                $nxt = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                if ($nxt < 0 || (int) $buf->glyphs[$nxt] !== $want) {
                    $ok = false;
                    break;
                }
                $matched[] = $nxt;
                $cur = $nxt;
            }
            if (! $ok) {
                continue;
            }

            $minCluster = (int) $buf->clusters[$pos];
            for ($c = 1; $c < $compCount; $c++) {
                $cl = (int) $buf->clusters[$matched[$c]];
                if ($cl < $minCluster) {
                    $minCluster = $cl;
                }
            }

            $ligId = $buf->nextLigId++;
            $buf->glyphs[$pos] = $ligGlyph;
            $buf->clusters[$pos] = $minCluster;
            $buf->ligId[$pos] = $ligId;
            $buf->ligComp[$pos] = 0;

            // Tag intervening marks between components with (ligId, component index)
            for ($c = 0; $c < $compCount - 1; $c++) {
                for ($m = $matched[$c] + 1; $m < $matched[$c + 1]; $m++) {
                    $buf->ligId[$m] = $ligId;
                    $buf->ligComp[$m] = $c + 1;
                    if ((int) $buf->clusters[$m] > $minCluster) {
                        $buf->clusters[$m] = $minCluster;
                    }
                }
            }
            // Delete matched components from last to second
            for ($c = $compCount - 1; $c >= 1; $c--) {
                $buf->delete($matched[$c]);
            }

            return 1;
        }

        return 0;
    }

    /**
     * Applies sequence lookup records to matched input positions.
     *
     * @param list<int> $positions
     */
    private static function applySeqLookups(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        array $positions,
        PHPFontBytes $records,
        int $recordCount,
        int $depth,
    ): void {
        for ($r = 0; $r < $recordCount; $r++) {
            $seqIdx = $records->u16($r * 4);
            $lkpIdx = $records->u16($r * 4 + 2);
            if (is_null($seqIdx) || is_null($lkpIdx) || $seqIdx >= count($positions)) {
                continue;
            }
            $target = $positions[$seqIdx];
            $before = $buf->count;
            self::applyLookupAt($lookupList, $gdef, $buf, $lkpIdx, $target, $depth + 1);
            $delta = $buf->count - $before;
            if ($delta !== 0) {
                for ($k = $seqIdx + 1; $k < count($positions); $k++) {
                    $positions[$k] += $delta;
                }
            }
        }
    }

    private static function context(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        PHPFontBytes $st,
        int $pos,
        int $flag,
        int $mfs,
        int $depth,
    ): int {
        $fmt = $st->u16(0);
        if ($fmt === 1) {
            $covOff = $st->u16(2);
            $setCount = $st->u16(4);
            if (is_null($covOff) || is_null($setCount) || $covOff >= $st->length) {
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
                    $nxt = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($nxt < 0 || (int) $buf->glyphs[$nxt] !== $want) {
                        $ok = false;
                        break;
                    }
                    $positions[] = $nxt;
                    $cur = $nxt;
                }
                if (! $ok) {
                    continue;
                }
                $recs = $rule->from(4 + ($gc - 1) * 2);
                if (! is_null($recs)) {
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $depth);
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
                    $nxt = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
                    if ($nxt < 0 || PHPOpenTypeLayout::classDef($cdef, (int) $buf->glyphs[$nxt]) !== $want) {
                        $ok = false;
                        break;
                    }
                    $positions[] = $nxt;
                    $cur = $nxt;
                }
                if (! $ok) {
                    continue;
                }
                $recs = $rule->from(4 + ($gc - 1) * 2);
                if (! is_null($recs)) {
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $depth);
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
                self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $depth);
            }

            return 1;
        }

        return 0;
    }

    private static function chainingContext(
        PHPFontBytes $lookupList,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        PHPFontBytes $st,
        int $pos,
        int $flag,
        int $mfs,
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
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $depth);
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
                    self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $depth);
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
                self::applySeqLookups($lookupList, $gdef, $buf, $positions, $recs, $sc, $depth);
            }

            return 1;
        }

        return 0;
    }

    private static function reverseChainSingle(
        PHPFontBytes $st,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        int $pos,
        int $flag,
        int $mfs,
    ): bool {
        $fmt = $st->u16(0);
        $covOff = $st->u16(2);
        if ($fmt !== 1 || is_null($covOff) || $covOff >= $st->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($st->from($covOff), (int) $buf->glyphs[$pos]);
        if ($ci < 0) {
            return false;
        }
        $at = 4;
        $bc = $st->u16($at);
        if (is_null($bc)) {
            return false;
        }
        $at += 2;
        $cur = $pos;
        for ($k = 0; $k < $bc; $k++) {
            $cOff = $st->u16($at + $k * 2);
            $cur = self::prevMatch($buf, $gdef, $cur - 1, $flag, $mfs);
            if ($cur < 0 || is_null($cOff) || PHPOpenTypeLayout::coverage($st->from($cOff), (int) $buf->glyphs[$cur]) < 0) {
                return false;
            }
        }
        $at += $bc * 2;
        $lc = $st->u16($at);
        if (is_null($lc)) {
            return false;
        }
        $at += 2;
        $cur = $pos;
        for ($k = 0; $k < $lc; $k++) {
            $cOff = $st->u16($at + $k * 2);
            $cur = self::nextMatch($buf, $gdef, $cur + 1, $flag, $mfs);
            if ($cur < 0 || is_null($cOff) || PHPOpenTypeLayout::coverage($st->from($cOff), (int) $buf->glyphs[$cur]) < 0) {
                return false;
            }
        }
        $at += $lc * 2;
        $subCount = $st->u16($at);
        if (is_null($subCount) || $ci >= $subCount) {
            return false;
        }
        $sub = $st->u16($at + 2 + $ci * 2);
        if (is_null($sub)) {
            return false;
        }
        $buf->glyphs[$pos] = $sub;

        return true;
    }
}
