<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * What GSUB and GPOS share, read as the c shaper reads it: GDEF, Coverage, ClassDef, the ScriptList, LangSys and
 * FeatureList with FeatureVariations, lookups and their subtables, Device and VariationIndex tables, and the OpenType
 * tags of ISO 15924 scripts and BCP 47 languages.
 */
final class PHPOpenTypeLayout
{
    public readonly ?PHPFontBytes $glyphClassDef;

    public readonly ?PHPFontBytes $markAttachClassDef;

    public readonly ?PHPFontBytes $markGlyphSetsDef;

    public readonly ?PHPItemVariationStore $ivs;

    private function __construct(
        ?PHPFontBytes $glyphClassDef,
        ?PHPFontBytes $markAttachClassDef,
        ?PHPFontBytes $markGlyphSetsDef,
        ?PHPItemVariationStore $ivs,
    ) {
        $this->glyphClassDef = $glyphClassDef;
        $this->markAttachClassDef = $markAttachClassDef;
        $this->markGlyphSetsDef = $markGlyphSetsDef;
        $this->ivs = $ivs;
    }

    public static function readGdef(PHPSfnt $sfnt, int $axisCount): self
    {
        $t = $sfnt->table('GDEF');
        if (is_null($t)) {
            return new self(null, null, null, null);
        }
        $major = $t->u16(0);
        $minor = $t->u16(2);
        $gcOff = $t->u16(4);
        $maOff = $t->u16(10);
        if ($major !== 1 || is_null($minor) || is_null($gcOff) || is_null($maOff)) {
            return new self(null, null, null, null);
        }

        $gc = ($gcOff !== 0 && $gcOff < $t->length) ? $t->from($gcOff) : null;
        $ma = ($maOff !== 0 && $maOff < $t->length) ? $t->from($maOff) : null;
        $mgs = null;
        if ($minor >= 2) {
            $mgsOff = $t->u16(12);
            if (! is_null($mgsOff) && $mgsOff !== 0 && $mgsOff < $t->length) {
                $mgs = $t->from($mgsOff);
            }
        }
        $ivs = null;
        if ($minor >= 3 && $axisCount > 0) {
            $ivsOff = $t->u32(14);
            if (! is_null($ivsOff) && $ivsOff !== 0 && $ivsOff < $t->length) {
                try {
                    $ivs = PHPItemVariationStore::read($t, $ivsOff, $axisCount, 'GDEF');
                } catch (TypographyException) {
                    $ivs = null;
                }
            }
        }

        return new self($gc, $ma, $mgs, $ivs);
    }

    public static function coverage(?PHPFontBytes $cov, int $glyph): int
    {
        if (is_null($cov)) {
            return -1;
        }
        $fmt = $cov->u16(0);
        if ($fmt === 1) {
            $count = $cov->u16(2);
            if (is_null($count) || 4 + $count * 2 > $cov->length) {
                return -1;
            }
            $lo = 0;
            $hi = $count;
            while ($lo < $hi) {
                $mid = $lo + intdiv($hi - $lo, 2);
                $g = $cov->u16(4 + $mid * 2);
                if ($glyph < $g) {
                    $hi = $mid;
                } elseif ($glyph > $g) {
                    $lo = $mid + 1;
                } else {
                    return $mid;
                }
            }

            return -1;
        }
        if ($fmt === 2) {
            $count = $cov->u16(2);
            if (is_null($count) || 4 + $count * 6 > $cov->length) {
                return -1;
            }
            $lo = 0;
            $hi = $count;
            while ($lo < $hi) {
                $mid = $lo + intdiv($hi - $lo, 2);
                $at = 4 + $mid * 6;
                $start = $cov->u16($at);
                $end = $cov->u16($at + 2);
                if ($glyph < $start) {
                    $hi = $mid;
                } elseif ($glyph > $end) {
                    $lo = $mid + 1;
                } else {
                    $startIdx = $cov->u16($at + 4);

                    return $startIdx + ($glyph - $start);
                }
            }

            return -1;
        }

        return -1;
    }

    public static function classDef(?PHPFontBytes $cdef, int $glyph): int
    {
        if (is_null($cdef)) {
            return 0;
        }
        $fmt = $cdef->u16(0);
        if ($fmt === 1) {
            $start = $cdef->u16(2);
            $count = $cdef->u16(4);
            if (is_null($start) || is_null($count)) {
                return 0;
            }
            if ($glyph < $start || $glyph >= $start + $count) {
                return 0;
            }

            return $cdef->u16(6 + ($glyph - $start) * 2) ?? 0;
        }
        if ($fmt === 2) {
            $count = $cdef->u16(2);
            if (is_null($count) || 4 + $count * 6 > $cdef->length) {
                return 0;
            }
            $lo = 0;
            $hi = $count;
            while ($lo < $hi) {
                $mid = $lo + intdiv($hi - $lo, 2);
                $at = 4 + $mid * 6;
                $start = $cdef->u16($at);
                $end = $cdef->u16($at + 2);
                if ($glyph < $start) {
                    $hi = $mid;
                } elseif ($glyph > $end) {
                    $lo = $mid + 1;
                } else {
                    return $cdef->u16($at + 4) ?? 0;
                }
            }

            return 0;
        }

        return 0;
    }

    /** A glyph's class in the GlyphClassDef, kept in a byte as the c shaper keeps it. */
    public function glyphClass(int $glyph): int
    {
        return self::classDef($this->glyphClassDef, $glyph) & 0xFF;
    }

    public function markAttachClass(int $glyph): int
    {
        return self::classDef($this->markAttachClassDef, $glyph);
    }

    public function markInSet(int $setIndex, int $glyph): bool
    {
        if (is_null($this->markGlyphSetsDef)) {
            return false;
        }
        $fmt = $this->markGlyphSetsDef->u16(0);
        $count = $this->markGlyphSetsDef->u16(2);
        if ($fmt !== 1 || is_null($count) || $setIndex >= $count) {
            return false;
        }
        $off = $this->markGlyphSetsDef->u32(4 + $setIndex * 4);
        if (is_null($off) || $off >= $this->markGlyphSetsDef->length) {
            return false;
        }

        return self::coverage($this->markGlyphSetsDef->from($off), $glyph) >= 0;
    }

    /** Whether GDEF has a GlyphClassDef, from which every glyph's class is taken. */
    public function hasGlyphClasses(): bool
    {
        return ! is_null($this->glyphClassDef);
    }

    /**
     * Whether a lookup with the given flag and mark filtering set skips a glyph of class $klass (1 base, 2 ligature,
     * 3 mark), as the c shaper decides it.
     */
    public function skip(int $lookupFlag, int $markSet, int $glyph, int $klass): bool
    {
        if (($lookupFlag & 0xFF1E) === 0) {
            return false;
        }
        if (($lookupFlag & 0x0002) !== 0 && $klass === 1) {
            return true;
        }
        if (($lookupFlag & 0x0004) !== 0 && $klass === 2) {
            return true;
        }
        if ($klass === 3) {
            if (($lookupFlag & 0x0008) !== 0) {
                return true;
            }
            $attachType = ($lookupFlag & 0xFF00) >> 8;
            if ($attachType !== 0 && $this->markAttachClass($glyph) !== $attachType) {
                return true;
            }
            if (($lookupFlag & 0x0010) !== 0 && ! $this->markInSet($markSet, $glyph)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Evaluates a VariationIndex table (format 0x8000) via GDEF's ItemVariationStore.
     *
     * @param ?list<int> $coords
     */
    public function deviceDelta(PHPFontBytes $parent, int $offset, ?array $coords): int
    {
        if ($offset === 0 || is_null($this->ivs) || is_null($coords) || $offset + 6 > $parent->length) {
            return 0;
        }
        $fmt = $parent->u16($offset + 4);
        if ($fmt !== 0x8000) {
            return 0;
        }
        $outer = $parent->u16($offset);
        $inner = $parent->u16($offset + 2);
        if (is_null($outer) || is_null($inner)) {
            return 0;
        }

        return $this->ivs->delta($outer, $inner, $coords);
    }

    /**
     * The sorted, distinct lookups of a GSUB or GPOS table for a script, a language and features, as the c shaper
     * collects them: the script's first OpenType tag the table has, else DFLT, dflt or latn; the language's LangSys,
     * else the script's default; the LangSys's required feature when $required, and those of its features whose tag
     * is one of $features. A feature's table is its FeatureVariations alternate at the coordinates where it has one.
     * hasKern is whether one of those features is 'kern', with lookups or none.
     *
     * @param list<string> $features
     * @param ?list<int> $coords normalized 16.16 coordinates
     * @return array{lookups: list<int>, hasKern: bool}
     */
    public static function collectLookups(
        PHPFontBytes $table,
        string $isoScript,
        string $bcp47,
        ?array $coords,
        int $axes,
        bool $required,
        array $features,
    ): array {
        $empty = ['lookups' => [], 'hasKern' => false];
        $scriptOff = $table->u16(4);
        $featOff = $table->u16(6);
        if ($table->length < 10 || $table->u16(0) !== 1 || is_null($scriptOff) || is_null($featOff)
            || $scriptOff >= $table->length || $featOff >= $table->length) {
            return $empty;
        }
        $scriptList = $table->from($scriptOff);
        $featList = $table->from($featOff);
        $script = null;
        foreach (self::scriptTags($isoScript) as $tag) {
            $script = self::findScript($scriptList, $tag);
            if (! is_null($script)) {
                break;
            }
        }
        $script ??= self::findScript($scriptList, 'DFLT')
            ?? self::findScript($scriptList, 'dflt')
            ?? self::findScript($scriptList, 'latn');
        if (is_null($script)) {
            return $empty;
        }
        $langSys = self::findLangSys($script, self::langTag($bcp47));
        if (is_null($langSys)) {
            return $empty;
        }
        $reqFeat = $langSys->u16(2);
        $featCount = $langSys->u16(4);
        if (is_null($reqFeat) || is_null($featCount) || 6 + $featCount * 2 > $langSys->length) {
            return $empty;
        }
        $fts = self::featureVariation($table, $coords, $axes);
        $lookups = [];
        if ($required && $reqFeat !== 0xFFFF) {
            self::addFeatureLookups($featList, $fts, $reqFeat, $lookups);
        }
        $totalFeats = $featList->u16(0) ?? 0;
        $want = array_flip(array_map(PHPFontBytes::tag(...), $features));
        $hasKern = false;
        for ($i = 0; $i < $featCount; $i++) {
            $fidx = $langSys->u16(6 + $i * 2);
            if ($fidx >= $totalFeats) {
                continue;
            }
            $ftag = $featList->u32(2 + $fidx * 6);
            if (is_null($ftag) || ! isset($want[$ftag])) {
                continue;
            }
            if ($ftag === PHPFontBytes::tag('kern')) {
                $hasKern = true;
            }
            self::addFeatureLookups($featList, $fts, $fidx, $lookups);
        }
        $lookups = array_values(array_unique($lookups));
        sort($lookups);

        return ['lookups' => $lookups, 'hasKern' => $hasKern];
    }

    /**
     * The FeatureTableSubstitution of the first FeatureVariationRecord whose conditions the coordinates meet, or null
     * when the table has no FeatureVariations (version 1.0) or none matches. A condition of format 1 is met where its
     * axis's normalized 16.16 coordinate, 0 for an axis past the face's or with no coordinates, lies from its minimum
     * to its maximum, each F2DOT14 times 4; a condition of any other format is not met, and a set of no conditions
     * always is.
     *
     * @param ?list<int> $coords
     */
    private static function featureVariation(PHPFontBytes $table, ?array $coords, int $axes): ?PHPFontBytes
    {
        $minor = $table->u16(2);
        $fvOff = $table->u32(10);
        if (is_null($minor) || $minor < 1 || is_null($fvOff) || $fvOff === 0 || $fvOff >= $table->length) {
            return null;
        }
        $fv = $table->from($fvOff);
        $count = $fv->u32(4);
        if (is_null($count)) {
            return null;
        }
        for ($r = 0; $r < $count; $r++) {
            $csOff = $fv->u32(8 + $r * 8);
            $ftsOff = $fv->u32(8 + $r * 8 + 4);
            if (is_null($csOff) || is_null($ftsOff)) {
                return null;
            }
            $met = true;
            if ($csOff !== 0) {
                if ($csOff >= $fv->length) {
                    continue;
                }
                $cs = $fv->from($csOff);
                $conds = $cs->u16(0);
                if (is_null($conds)) {
                    continue;
                }
                for ($c = 0; $c < $conds && $met; $c++) {
                    $cOff = $cs->u32(2 + $c * 4);
                    if (is_null($cOff) || $cOff >= $cs->length) {
                        $met = false;
                        break;
                    }
                    $cond = $cs->from($cOff);
                    $fmt = $cond->u16(0);
                    $axis = $cond->u16(2);
                    $lo = $cond->i16(4);
                    $hi = $cond->i16(6);
                    if ($fmt !== 1 || is_null($axis) || is_null($lo) || is_null($hi)) {
                        $met = false;
                        break;
                    }
                    $coord = ! is_null($coords) && $axis < $axes ? $coords[$axis] : 0;
                    $met = $lo * 4 <= $coord && $coord <= $hi * 4;
                }
            }
            if ($met) {
                return $ftsOff === 0 || $ftsOff >= $fv->length ? null : $fv->from($ftsOff);
            }
        }

        return null;
    }

    /**
     * Adds the lookups of feature $index: its table's alternate in the chosen substitution when it has one, else the
     * FeatureList's own; none when neither holds.
     *
     * @param list<int> $lookups
     */
    private static function addFeatureLookups(PHPFontBytes $featList, ?PHPFontBytes $fts, int $index, array &$lookups): void
    {
        $feature = self::featureTable($featList, $fts, $index);
        if (is_null($feature)) {
            return;
        }
        $count = $feature->u16(2);
        if (is_null($count) || 4 + $count * 2 > $feature->length) {
            return;
        }
        for ($i = 0; $i < $count; $i++) {
            $lookups[] = $feature->u16(4 + $i * 2);
        }
    }

    private static function featureTable(PHPFontBytes $featList, ?PHPFontBytes $fts, int $index): ?PHPFontBytes
    {
        $subs = is_null($fts) ? null : $fts->u16(4);
        for ($i = 0; ! is_null($subs) && $i < $subs; $i++) {
            $at = $fts->u16(6 + $i * 6);
            $alt = $fts->u32(6 + $i * 6 + 2);
            if (is_null($at) || is_null($alt)) {
                break;
            }
            if ($at === $index) {
                return $alt >= $fts->length ? null : $fts->from($alt);
            }
        }
        $count = $featList->u16(0);
        $off = $featList->u16(2 + $index * 6 + 4);
        if (is_null($count) || $index >= $count || is_null($off) || $off >= $featList->length) {
            return null;
        }

        return $featList->from($off);
    }

    private static function findScript(PHPFontBytes $list, string $tag): ?PHPFontBytes
    {
        $number = PHPFontBytes::tag($tag);
        $count = $list->u16(0);
        if (is_null($count) || 2 + $count * 6 > $list->length) {
            return null;
        }
        for ($i = 0; $i < $count; $i++) {
            $at = 2 + $i * 6;
            if ($list->u32($at) === $number) {
                $off = $list->u16($at + 4);
                if ($off < $list->length) {
                    return $list->from($off);
                }
            }
        }

        return null;
    }

    private static function findLangSys(PHPFontBytes $script, ?string $langTag): ?PHPFontBytes
    {
        $defOff = $script->u16(0);
        $count = $script->u16(2);
        if (is_null($defOff) || is_null($count)) {
            return null;
        }
        if (! is_null($langTag) && 4 + $count * 6 <= $script->length) {
            $number = PHPFontBytes::tag($langTag);
            for ($i = 0; $i < $count; $i++) {
                $at = 4 + $i * 6;
                if ($script->u32($at) === $number) {
                    $off = $script->u16($at + 4);
                    if ($off < $script->length) {
                        return $script->from($off);
                    }
                }
            }
        }
        if ($defOff !== 0 && $defOff < $script->length) {
            return $script->from($defOff);
        }

        return null;
    }

    /**
     * Lookup $index of a GSUB or GPOS table: its type, flag, mark filtering set (0 without the flag), its bytes and
     * its subtables' count; null where it does not hold.
     *
     * @return ?array{type: int, flag: int, markSet: int, lookup: PHPFontBytes, subtables: int}
     */
    public static function lookup(PHPFontBytes $table, int $index): ?array
    {
        $llOff = $table->u16(8);
        if (is_null($llOff) || $llOff >= $table->length) {
            return null;
        }
        $list = $table->from($llOff);
        $count = $list->u16(0);
        if (is_null($count) || $index >= $count) {
            return null;
        }
        $off = $list->u16(2 + $index * 2);
        if (is_null($off) || $off >= $list->length) {
            return null;
        }
        $lookup = $list->from($off);
        $type = $lookup->u16(0);
        $flag = $lookup->u16(2);
        $subtables = $lookup->u16(4);
        if (is_null($type) || is_null($flag) || is_null($subtables) || 6 + $subtables * 2 > $lookup->length) {
            return null;
        }
        $markSet = ($flag & 0x0010) !== 0 ? ($lookup->u16(6 + $subtables * 2) ?? 0) : 0;

        return ['type' => $type, 'flag' => $flag, 'markSet' => $markSet, 'lookup' => $lookup, 'subtables' => $subtables];
    }

    /** Subtable $i of a lookup's bytes, or null where its offset does not hold. */
    public static function subtable(PHPFontBytes $lookup, int $i): ?PHPFontBytes
    {
        $off = $lookup->u16(6 + $i * 2);

        return is_null($off) || $off >= $lookup->length ? null : $lookup->from($off);
    }

    /**
     * The type a subtable is applied as and the subtable it is applied to: its lookup's own, or for an Extension
     * ($extension, 7 in GSUB and 9 in GPOS) the type and subtable it wraps; type 0 for an Extension that does not
     * hold, or that wraps another Extension.
     *
     * @return array{int, PHPFontBytes}
     */
    public static function resolved(int $type, int $extension, PHPFontBytes $sub): array
    {
        if ($type !== $extension) {
            return [$type, $sub];
        }
        $inner = $sub->u16(2);
        $off = $sub->u32(4);
        if ($sub->u16(0) !== 1 || is_null($inner) || $inner === $extension || is_null($off) || $off >= $sub->length) {
            return [0, $sub];
        }

        return [$inner, $sub->from($off)];
    }

    /**
     * The type a lookup is applied as: its first subtable's. An Extension lookup's subtables all wrap one type, so a
     * subtable that wraps another is passed over, as one that does not hold is.
     */
    public static function lookupType(int $type, int $extension, PHPFontBytes $lookup, int $subtables): int
    {
        if ($type !== $extension) {
            return $type;
        }
        $first = $subtables === 0 ? null : self::subtable($lookup, 0);

        return is_null($first) ? 0 : self::resolved($type, $extension, $first)[0];
    }

    /**
     * The backtrack, input, lookahead and record arrays of a chaining rule from $at: each one's count and place, or
     * null where they do not fit. A rule of format 3 lists its every input coverage; one of format 1 or 2 its input
     * after the first glyph.
     *
     * @return ?array{int, int, int, int, int, int, int, int}
     */
    public static function chainParts(PHPFontBytes $rule, int $at, bool $allInput): ?array
    {
        $btCount = $rule->u16($at);
        if (is_null($btCount)) {
            return null;
        }
        $at += 2;
        if ($at + $btCount * 2 + 2 > $rule->length) {
            return null;
        }
        $btAt = $at;
        $at += $btCount * 2;
        $inCount = $rule->u16($at);
        $at += 2;
        $inBytes = ($allInput ? $inCount : $inCount - 1) * 2;
        if ($inCount === 0 || $at + $inBytes + 2 > $rule->length) {
            return null;
        }
        $inAt = $at;
        $at += $inBytes;
        $laCount = $rule->u16($at);
        $at += 2;
        if ($at + $laCount * 2 + 2 > $rule->length) {
            return null;
        }
        $laAt = $at;
        $at += $laCount * 2;
        $recordCount = $rule->u16($at);
        $at += 2;
        if ($at + $recordCount * 4 > $rule->length) {
            return null;
        }

        return [$btCount, $btAt, $inCount, $inAt, $laCount, $laAt, $recordCount, $at];
    }

    /**
     * An ISO 15924 code's OpenType script tags, as the c shaper takes them: an Indic script's version 2 tag then its
     * first; Hiragana and Katakana 'kana'; Lao, N'Ko, Vai and Yi by the tags that are not their codes in lower case;
     * Common, Inherited and Unknown 'DFLT'; any other its code in lower case.
     *
     * @return list<string>
     */
    private static function scriptTags(string $iso): array
    {
        return match ($iso) {
            'Beng' => ['bng2', 'beng'],
            'Deva' => ['dev2', 'deva'],
            'Gujr' => ['gjr2', 'gujr'],
            'Guru' => ['gur2', 'guru'],
            'Knda' => ['knd2', 'knda'],
            'Mlym' => ['mlm2', 'mlym'],
            'Mymr' => ['mym2', 'mymr'],
            'Orya' => ['ory2', 'orya'],
            'Taml' => ['tml2', 'taml'],
            'Telu' => ['tel2', 'telu'],
            'Hira', 'Kana' => ['kana'],
            'Laoo' => ['lao '],
            'Nkoo' => ['nko '],
            'Vaii' => ['vai '],
            'Yiii' => ['yi  '],
            'Zyyy', 'Zinh', 'Zzzz' => ['DFLT'],
            default => [strtolower($iso)],
        };
    }

    /**
     * A BCP 47 tag's OpenType language tag, as the c shaper takes it: the first subtag in lower case through its
     * table; Chinese by its script or region. Null for none.
     */
    private static function langTag(string $bcp47): ?string
    {
        $nul = strpos($bcp47, "\0");
        $lower = strtolower(substr($nul === false ? $bcp47 : substr($bcp47, 0, $nul), 0, 63));
        if ($lower === '') {
            return null;
        }
        $p = min(strcspn($lower, '-_'), 15);
        $primary = substr($lower, 0, $p);
        $rest = $p < strlen($lower) ? substr($lower, $p + 1) : '';

        if ($primary === 'zh') {
            if (str_contains($rest, 'hant') || str_contains($rest, 'tw')) {
                return 'ZHT ';
            }
            if (str_contains($rest, 'hk') || str_contains($rest, 'mo')) {
                return 'ZHH ';
            }

            return 'ZHS ';
        }

        return match ($primary) {
            'am' => 'AMH ', 'ar' => 'ARA ', 'az' => 'AZE ', 'bg' => 'BGR ', 'bn' => 'BEN ', 'bo' => 'TIB ',
            'ca' => 'CAT ', 'cs' => 'CSY ', 'da' => 'DAN ', 'de' => 'DEU ', 'el' => 'ELL ', 'en' => 'ENG ',
            'es' => 'ESP ', 'et' => 'ETI ', 'eu' => 'EUQ ', 'fa' => 'FAR ', 'fi' => 'FIN ', 'fr' => 'FRA ',
            'gu' => 'GUJ ', 'he' => 'IWR ', 'hi' => 'HIN ', 'hr' => 'HRV ', 'hu' => 'HUN ', 'hy' => 'HYE ',
            'id' => 'IND ', 'is' => 'ISL ', 'it' => 'ITA ', 'iw' => 'IWR ', 'ja' => 'JAN ', 'ka' => 'KAT ',
            'km' => 'KHM ', 'kn' => 'KAN ', 'ko' => 'KOR ', 'lo' => 'LAO ', 'lt' => 'LTH ', 'lv' => 'LVI ',
            'mk' => 'MKD ', 'ml' => 'MAL ', 'mr' => 'MAR ', 'ms' => 'MLY ', 'my' => 'BRM ', 'nb' => 'NOR ',
            'ne' => 'NEP ', 'nl' => 'NLD ', 'nn' => 'NYN ', 'no' => 'NOR ', 'or' => 'ORI ', 'pa' => 'PAN ',
            'pl' => 'PLK ', 'pt' => 'PTG ', 'ro' => 'ROM ', 'ru' => 'RUS ', 'sa' => 'SAN ', 'si' => 'SNH ',
            'sk' => 'SKY ', 'sl' => 'SLV ', 'sr' => 'SRB ', 'sv' => 'SVE ', 'sw' => 'SWK ', 'ta' => 'TAM ',
            'te' => 'TEL ', 'th' => 'THA ', 'tl' => 'TGL ', 'tr' => 'TRK ', 'uk' => 'UKR ', 'ur' => 'URD ',
            'vi' => 'VIT ',
            default => null,
        };
    }
}
