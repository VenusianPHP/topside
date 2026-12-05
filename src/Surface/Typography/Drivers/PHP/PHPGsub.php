<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * OpenType GSUB lookups, as the c shaper applies them: Single (1), Multiple (2), Alternate (3), Ligature (4), Context
 * (5), Chaining Context (6), Extension (7) and Reverse Chaining Single (8).
 */
final class PHPGsub
{
    private const int MAX_DEPTH = 64;

    /**
     * A lookup applied over the whole buffer: from the last glyph back to the first for Reverse Chaining (8), else from
     * the first on. A subtable that applies says where the lookup goes on, past what it matched or made; where none
     * applies, the lookup goes on at the next glyph. Each step leaves fewer glyphs ahead of the place than before, so
     * the pass ends.
     */
    public static function applyLookup(PHPFontBytes $gsub, PHPOpenTypeLayout $gdef, PHPShapedBuffer $buf, int $index): void
    {
        $info = $buf->stop === PHPShapedBuffer::OK && $buf->count() > 0 ? PHPOpenTypeLayout::lookup($gsub, $index) : null;
        if (is_null($info)) {
            return;
        }
        ['type' => $type, 'flag' => $flag, 'markSet' => $markSet, 'lookup' => $lookup, 'subtables' => $subtables] = $info;
        $lookupType = PHPOpenTypeLayout::lookupType($type, 7, $lookup, $subtables);
        if ($lookupType === 0) {
            return;
        }
        if ($lookupType === 8) {
            for ($i = $buf->count(); $i > 0; $i--) {
                $pos = $i - 1;
                if (! $gdef->skip($flag, $markSet, $buf->items[$pos]['glyph'], $buf->items[$pos]['klass'])) {
                    self::try($gsub, $gdef, $buf, $type, $lookupType, $lookup, $subtables, $flag, $markSet, $pos, 0);
                }
            }

            return;
        }
        $pos = 0;
        while ($pos < $buf->count() && $buf->stop === PHPShapedBuffer::OK) {
            if ($gdef->skip($flag, $markSet, $buf->items[$pos]['glyph'], $buf->items[$pos]['klass'])
                || ! self::try($gsub, $gdef, $buf, $type, $lookupType, $lookup, $subtables, $flag, $markSet, $pos, 0)) {
                $pos++;
            }
        }
    }

    /**
     * A lookup applied at one place from a context or chaining rule. Each such application spends one of the buffer's
     * ops; with none left the buffer stops. A Reverse Chaining lookup is applied only on its own, never from a rule.
     */
    private static function applyAt(PHPFontBytes $gsub, PHPOpenTypeLayout $gdef, PHPShapedBuffer $buf, int $index, int &$pos, int $depth): bool
    {
        if ($buf->stop !== PHPShapedBuffer::OK || $depth >= self::MAX_DEPTH || $pos >= $buf->count()) {
            return false;
        }
        if ($buf->opsLeft === 0) {
            $buf->stop = PHPShapedBuffer::TOO_DEEP;

            return false;
        }
        $buf->opsLeft--;
        $info = PHPOpenTypeLayout::lookup($gsub, $index);
        if (is_null($info)) {
            return false;
        }
        ['type' => $type, 'flag' => $flag, 'markSet' => $markSet, 'lookup' => $lookup, 'subtables' => $subtables] = $info;
        $lookupType = PHPOpenTypeLayout::lookupType($type, 7, $lookup, $subtables);
        if ($lookupType === 0 || $lookupType === 8
            || $gdef->skip($flag, $markSet, $buf->items[$pos]['glyph'], $buf->items[$pos]['klass'])) {
            return false;
        }

        return self::try($gsub, $gdef, $buf, $type, $lookupType, $lookup, $subtables, $flag, $markSet, $pos, $depth);
    }

    /** Tries a lookup's subtables at $pos, in order, until one applies; each subtable as the lookup's type. */
    private static function try(
        PHPFontBytes $gsub,
        PHPOpenTypeLayout $gdef,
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
            [$resolved, $inner] = PHPOpenTypeLayout::resolved($type, 7, $sub);
            if ($resolved !== $lookupType) {
                continue;
            }
            $applied = match ($lookupType) {
                1 => self::single($inner, $gdef, $buf, $pos),
                2 => self::multiple($inner, $gdef, $buf, $pos),
                3 => self::alternate($inner, $gdef, $buf, $pos),
                4 => self::ligature($inner, $gdef, $flag, $markSet, $buf, $pos),
                5 => self::context($gsub, $inner, $gdef, $flag, $markSet, $buf, $pos, $depth),
                6 => self::chaining($gsub, $inner, $gdef, $flag, $markSet, $buf, $pos, $depth),
                8 => self::reverseChain($inner, $gdef, $flag, $markSet, $buf, $pos),
                default => false,
            };
            if ($applied) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gives a glyph a new glyph number from a substitution. It is marked substituted, and its class is the new
     * glyph's in GDEF when GDEF has a GlyphClassDef; without one it is $guess when that is not 0, and else stays.
     *
     * @param array<string, int|bool> $g
     * @return array<string, int|bool>
     */
    private static function set(array $g, int $glyph, PHPOpenTypeLayout $gdef, int $guess): array
    {
        $g['glyph'] = $glyph;
        $g['substituted'] = true;
        if ($gdef->hasGlyphClasses()) {
            $g['klass'] = $gdef->glyphClass($glyph);
        } elseif ($guess !== 0) {
            $g['klass'] = $guess;
        }

        return $g;
    }

    private static function single(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, PHPShapedBuffer $buf, int &$pos): bool
    {
        $fmt = $sub->u16(0);
        $covOff = $sub->u16(2);
        if (is_null($fmt) || is_null($covOff) || $covOff >= $sub->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
        if ($ci < 0) {
            return false;
        }
        if ($fmt === 1) {
            $delta = $sub->i16(4);
            if (is_null($delta)) {
                return false;
            }
            $buf->items[$pos] = self::set($buf->items[$pos], ($buf->items[$pos]['glyph'] + $delta) & 0xFFFF, $gdef, 0);
            $pos++;

            return true;
        }
        if ($fmt === 2) {
            $count = $sub->u16(4);
            $gid = is_null($count) || $ci >= $count ? null : $sub->u16(6 + $ci * 2);
            if (is_null($gid)) {
                return false;
            }
            $buf->items[$pos] = self::set($buf->items[$pos], $gid, $gdef, 0);
            $pos++;

            return true;
        }

        return false;
    }

    private static function multiple(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, PHPShapedBuffer $buf, int &$pos): bool
    {
        $covOff = $sub->u16(2);
        $seqCount = $sub->u16(4);
        if ($sub->u16(0) !== 1 || is_null($covOff) || is_null($seqCount) || $covOff >= $sub->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
        $seqOff = $ci < 0 || $ci >= $seqCount ? null : $sub->u16(6 + $ci * 2);
        if (is_null($seqOff) || $seqOff >= $sub->length) {
            return false;
        }
        $seq = $sub->from($seqOff);
        $count = $seq->u16(0);
        if (is_null($count) || 2 + $count * 2 > $seq->length) {
            return false;
        }
        $orig = $buf->items[$pos];
        if ($count === 0) {
            $buf->splice($pos, 1, []);

            return true;
        }
        $insert = [];
        for ($i = 0; $i < $count; $i++) {
            $insert[] = self::set($orig, $seq->u16(2 + $i * 2), $gdef, 0);
        }
        if (! $buf->splice($pos, 1, $insert)) {
            return false;
        }
        $pos += $count;

        return true;
    }

    private static function alternate(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, PHPShapedBuffer $buf, int &$pos): bool
    {
        $covOff = $sub->u16(2);
        $setCount = $sub->u16(4);
        if ($sub->u16(0) !== 1 || is_null($covOff) || is_null($setCount) || $covOff >= $sub->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
        $setOff = $ci < 0 || $ci >= $setCount ? null : $sub->u16(6 + $ci * 2);
        if (is_null($setOff) || $setOff >= $sub->length) {
            return false;
        }
        $set = $sub->from($setOff);
        $count = $set->u16(0);
        $gid = $set->u16(2);
        if (is_null($count) || $count === 0 || is_null($gid)) {
            return false;
        }
        $buf->items[$pos] = self::set($buf->items[$pos], $gid, $gdef, 0);
        $pos++;

        return true;
    }

    private static function ligature(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, int $flag, int $markSet, PHPShapedBuffer $buf, int &$pos): bool
    {
        $covOff = $sub->u16(2);
        $setCount = $sub->u16(4);
        if ($sub->u16(0) !== 1 || is_null($covOff) || is_null($setCount) || $covOff >= $sub->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
        $setOff = $ci < 0 || $ci >= $setCount ? null : $sub->u16(6 + $ci * 2);
        if (is_null($setOff) || $setOff >= $sub->length) {
            return false;
        }
        $set = $sub->from($setOff);
        $ligCount = $set->u16(0);
        if (is_null($ligCount)) {
            return false;
        }
        for ($i = 0; $i < $ligCount; $i++) {
            $ligOff = $set->u16(2 + $i * 2);
            if (is_null($ligOff) || $ligOff >= $set->length) {
                continue;
            }
            $lig = $set->from($ligOff);
            $ligGlyph = $lig->u16(0);
            $compCount = $lig->u16(2);
            if (is_null($ligGlyph) || is_null($compCount) || $compCount < 1 || 4 + ($compCount - 1) * 2 > $lig->length) {
                continue;
            }
            $matched = [$pos];
            $ok = true;
            $cur = $pos;
            for ($c = 1; $c < $compCount; $c++) {
                $next = $buf->next($gdef, $flag, $markSet, $cur + 1);
                if ($next < 0 || $buf->items[$next]['glyph'] !== $lig->u16(4 + ($c - 1) * 2)) {
                    $ok = false;
                    break;
                }
                $matched[] = $next;
                $cur = $next;
            }
            if (! $ok) {
                continue;
            }
            // The ligature takes the first component's place and the lowest cluster; it is a ligature unless all its
            // components were marks.
            $minCluster = $buf->items[$matched[0]]['cluster'];
            $marksOnly = true;
            $buf->nextLigId = ($buf->nextLigId + 1) & 0xFFFF;
            if ($buf->nextLigId === 0) {
                $buf->nextLigId = 1;
            }
            $ligId = $buf->nextLigId;
            foreach ($matched as $m) {
                $minCluster = min($minCluster, $buf->items[$m]['cluster']);
                $marksOnly = $marksOnly && $buf->items[$m]['klass'] === 3;
            }
            $first = self::set($buf->items[$matched[0]], $ligGlyph, $gdef, $marksOnly ? 0 : 2);
            $first['cluster'] = $minCluster;
            $first['ligId'] = $ligId;
            $first['ligComp'] = 0;
            $buf->items[$matched[0]] = $first;
            // Marks skipped between components take the ligature's id and the number, from 1, of the component they
            // follow; 0 is the ligature's own.
            for ($c = 0; $c + 1 < $compCount; $c++) {
                for ($k = $matched[$c] + 1; $k < $matched[$c + 1]; $k++) {
                    $buf->items[$k]['ligId'] = $ligId;
                    $buf->items[$k]['ligComp'] = $c + 1;
                    $buf->items[$k]['cluster'] = min($buf->items[$k]['cluster'], $minCluster);
                }
            }
            for ($c = $compCount; $c > 1; $c--) {
                $buf->splice($matched[$c - 1], 1, []);
            }
            $pos++;

            return true;
        }

        return false;
    }

    /**
     * Applies a rule's SequenceLookupRecords at the matched input glyphs, and answers where the lookup goes on: the
     * glyph after the input. The glyphs after the input are counted before the records run, and the place is the
     * buffer's length less that count after them, or 0 when fewer than that are left.
     *
     * @param list<int> $matched
     */
    private static function records(
        PHPFontBytes $gsub,
        PHPOpenTypeLayout $gdef,
        PHPShapedBuffer $buf,
        array $matched,
        PHPFontBytes $records,
        int $at,
        int $count,
        int $depth,
    ): int {
        $n = count($matched);
        $after = $buf->count() - ($matched[$n - 1] + 1);
        for ($r = 0; $r < $count && $buf->stop === PHPShapedBuffer::OK; $r++) {
            $seqIndex = $records->u16($at + $r * 4);
            $lookupIndex = $records->u16($at + $r * 4 + 2);
            if (is_null($seqIndex) || is_null($lookupIndex)) {
                break;
            }
            if ($seqIndex >= $n || $matched[$seqIndex] >= $buf->count()) {
                continue;
            }
            $oldCount = $buf->count();
            $place = $matched[$seqIndex];
            if (self::applyAt($gsub, $gdef, $buf, $lookupIndex, $place, $depth + 1)) {
                $delta = $buf->count() - $oldCount;
                if ($delta !== 0) {
                    for ($k = $seqIndex + 1; $k < $n; $k++) {
                        $matched[$k] = max(0, $matched[$k] + $delta);
                    }
                }
            }
        }

        return $buf->count() >= $after ? $buf->count() - $after : 0;
    }

    private static function context(
        PHPFontBytes $gsub,
        PHPFontBytes $sub,
        PHPOpenTypeLayout $gdef,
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
                    $pos = self::records($gsub, $gdef, $buf, $matched, $rule, 4 + ($inputCount - 1) * 2, $recordCount, $depth);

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
                $pos = self::records($gsub, $gdef, $buf, $matched, $sub, 6 + $inputCount * 2, $recordCount, $depth);

                return true;
            }
        }

        return false;
    }

    private static function chaining(
        PHPFontBytes $gsub,
        PHPFontBytes $sub,
        PHPOpenTypeLayout $gdef,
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
                    $pos = self::records($gsub, $gdef, $buf, $matched, $rule, $recordsAt, $recordCount, $depth);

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
                $pos = self::records($gsub, $gdef, $buf, $matched, $sub, $recordsAt, $recordCount, $depth);

                return true;
            }
        }

        return false;
    }

    private static function reverseChain(PHPFontBytes $sub, PHPOpenTypeLayout $gdef, int $flag, int $markSet, PHPShapedBuffer $buf, int $pos): bool
    {
        $covOff = $sub->u16(2);
        if ($sub->u16(0) !== 1 || is_null($covOff) || $covOff >= $sub->length) {
            return false;
        }
        $ci = PHPOpenTypeLayout::coverage($sub->from($covOff), $buf->items[$pos]['glyph']);
        $btCount = $sub->u16(4);
        if ($ci < 0 || is_null($btCount)) {
            return false;
        }
        $at = 6;
        if ($at + $btCount * 2 + 2 > $sub->length) {
            return false;
        }
        $btAt = $at;
        $at += $btCount * 2;
        $laCount = $sub->u16($at);
        $at += 2;
        if ($at + $laCount * 2 + 2 > $sub->length) {
            return false;
        }
        $laAt = $at;
        $at += $laCount * 2;
        $subCount = $sub->u16($at);
        $at += 2;
        if ($ci >= $subCount || $at + $subCount * 2 > $sub->length) {
            return false;
        }
        if (! $buf->backtrack($gdef, $flag, $markSet, $pos, $sub, $btCount, $sub, $btAt, 3, null)
            || ! $buf->lookahead($gdef, $flag, $markSet, $pos, $sub, $laCount, $sub, $laAt, 3, null)) {
            return false;
        }
        $buf->items[$pos] = self::set($buf->items[$pos], $sub->u16($at + $ci * 2), $gdef, 0);

        return true;
    }
}
