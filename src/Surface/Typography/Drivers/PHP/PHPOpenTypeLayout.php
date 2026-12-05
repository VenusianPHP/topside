<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * OpenType Layout shared primitives: GDEF, Coverage, ClassDef, ScriptList/LangSys/FeatureList, Device/VariationIndex,
 * and ISO 15924 / BCP 47 tag mapping, matching ext-letters' src/otlayout.c.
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
            if (is_null($start) || is_null($count) || 6 + $count * 2 > $cdef->length) {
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

    public function glyphClass(int $glyph): int
    {
        return self::classDef($this->glyphClassDef, $glyph);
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

    public function skipGlyph(int $glyph, int $lookupFlag, int $markFilterSet): bool
    {
        if ($lookupFlag === 0) {
            return false;
        }
        $cls = $this->glyphClass($glyph);
        if (($lookupFlag & 0x0002) !== 0 && $cls === 1) {
            return true;
        }
        if (($lookupFlag & 0x0004) !== 0 && $cls === 2) {
            return true;
        }
        if (($lookupFlag & 0x0008) !== 0 && $cls === 3) {
            return true;
        }
        $maType = ($lookupFlag >> 8) & 0xFF;
        if ($maType !== 0 && $cls === 3) {
            if ($this->markAttachClass($glyph) !== $maType) {
                return true;
            }
        }
        if (($lookupFlag & 0x0010) !== 0 && $cls === 3) {
            if (! $this->markInSet($markFilterSet, $glyph)) {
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
     * Collects sorted unique lookup indices for the requested script, language, and feature tags.
     *
     * @param list<string> $featureTags
     * @return array{lookups: list<int>, hasKern: bool}
     */
    public static function collectLookups(
        PHPFontBytes $table,
        string $isoScript,
        string $bcp47Lang,
        array $featureTags,
    ): array {
        $empty = ['lookups' => [], 'hasKern' => false];
        $scriptListOff = $table->u16(4);
        $featureListOff = $table->u16(6);
        $lookupListOff = $table->u16(8);
        if (is_null($scriptListOff) || is_null($featureListOff) || is_null($lookupListOff)) {
            return $empty;
        }
        if ($scriptListOff >= $table->length || $featureListOff >= $table->length || $lookupListOff >= $table->length) {
            return $empty;
        }

        $scriptList = $table->from($scriptListOff);
        $featureList = $table->from($featureListOff);
        $lookupList = $table->from($lookupListOff);
        if (is_null($scriptList) || is_null($featureList) || is_null($lookupList)) {
            return $empty;
        }
        $lookupCount = $lookupList->u16(0);
        if (is_null($lookupCount) || $lookupCount === 0) {
            return $empty;
        }

        $scriptTags = self::otScriptTags($isoScript);
        $scriptTbl = null;
        foreach ($scriptTags as $st) {
            $scriptTbl = self::findTagTable($scriptList, $st);
            if (! is_null($scriptTbl)) {
                break;
            }
        }
        if (is_null($scriptTbl)) {
            return $empty;
        }

        $langSys = self::findLangSys($scriptTbl, self::otLangTag($bcp47Lang));
        if (is_null($langSys)) {
            return $empty;
        }

        $reqIdx = $langSys->u16(2);
        $featCount = $langSys->u16(4);
        $flCount = $featureList->u16(0);
        if (is_null($reqIdx) || is_null($featCount) || is_null($flCount)) {
            return $empty;
        }

        $wantSet = array_flip($featureTags);
        $seen = [];
        $hasKern = false;

        $addFeature = static function (int $fi, string $tag) use ($featureList, $flCount, $lookupCount, &$seen, &$hasKern): void {
            if ($fi >= $flCount) {
                return;
            }
            $fOff = $featureList->u16(2 + $fi * 6 + 4);
            if (is_null($fOff) || $fOff >= $featureList->length) {
                return;
            }
            $ft = $featureList->from($fOff);
            if (is_null($ft)) {
                return;
            }
            $lc = $ft->u16(2);
            if (is_null($lc)) {
                return;
            }
            if ($tag === 'kern' && $lc > 0) {
                $hasKern = true;
            }
            for ($k = 0; $k < $lc; $k++) {
                $li = $ft->u16(4 + $k * 2);
                if (! is_null($li) && $li < $lookupCount) {
                    $seen[$li] = true;
                }
            }
        };

        if ($reqIdx !== 0xFFFF && $reqIdx < $flCount) {
            $reqTag = $featureList->raw(2 + $reqIdx * 6, 4) ?? '';
            $addFeature($reqIdx, $reqTag);
        }
        for ($i = 0; $i < $featCount; $i++) {
            $fi = $langSys->u16(6 + $i * 2);
            if (is_null($fi) || $fi >= $flCount) {
                continue;
            }
            $tag = $featureList->raw(2 + $fi * 6, 4);
            if (! is_null($tag) && isset($wantSet[$tag])) {
                $addFeature($fi, $tag);
            }
        }

        if ($seen === []) {
            return ['lookups' => [], 'hasKern' => $hasKern];
        }
        $out = array_keys($seen);
        sort($out);

        return ['lookups' => $out, 'hasKern' => $hasKern];
    }

    private static function findTagTable(PHPFontBytes $list, string $tag): ?PHPFontBytes
    {
        $count = $list->u16(0);
        if (is_null($count) || 2 + $count * 6 > $list->length) {
            return null;
        }
        for ($i = 0; $i < $count; $i++) {
            $at = 2 + $i * 6;
            if ($list->raw($at, 4) === $tag) {
                $off = $list->u16($at + 4);
                if (! is_null($off) && $off < $list->length) {
                    return $list->from($off);
                }
            }
        }

        return null;
    }

    private static function findLangSys(PHPFontBytes $scriptTbl, ?string $langTag): ?PHPFontBytes
    {
        $defOff = $scriptTbl->u16(0);
        $count = $scriptTbl->u16(2);
        if (is_null($defOff) || is_null($count)) {
            return null;
        }
        if (! is_null($langTag) && 4 + $count * 6 <= $scriptTbl->length) {
            for ($i = 0; $i < $count; $i++) {
                $at = 4 + $i * 6;
                if ($scriptTbl->raw($at, 4) === $langTag) {
                    $off = $scriptTbl->u16($at + 4);
                    if (! is_null($off) && $off < $scriptTbl->length) {
                        return $scriptTbl->from($off);
                    }
                }
            }
        }
        if ($defOff !== 0 && $defOff < $scriptTbl->length) {
            return $scriptTbl->from($defOff);
        }

        return null;
    }

    /** @return list<string> */
    private static function otScriptTags(string $iso): array
    {
        if (strlen($iso) !== 4 || $iso === 'Zyyy' || $iso === 'Zinh' || $iso === 'Zzzz') {
            return ['DFLT'];
        }
        $v2 = match ($iso) {
            'Beng' => 'bng2',
            'Deva' => 'dev2',
            'Gujr' => 'gjr2',
            'Guru' => 'gur2',
            'Knda' => 'knd2',
            'Mlym' => 'mlm2',
            'Orya' => 'ory2',
            'Taml' => 'tml2',
            'Telu' => 'tel2',
            'Mymr' => 'mym2',
            default => null,
        };
        $v1 = match ($iso) {
            'Latn' => 'latn', 'Cyrl' => 'cyrl', 'Grek' => 'grek', 'Arab' => 'arab',
            'Hebr' => 'hebr', 'Armn' => 'armn', 'Geor' => 'geor', 'Deva' => 'deva',
            'Beng' => 'beng', 'Guru' => 'guru', 'Gujr' => 'gujr', 'Orya' => 'orya',
            'Taml' => 'taml', 'Telu' => 'telu', 'Knda' => 'knda', 'Mlym' => 'mlym',
            'Sinh' => 'sinh', 'Thai' => 'thai', 'Laoo' => 'lao ', 'Tibt' => 'tibt',
            'Mymr' => 'mymr', 'Khmr' => 'khmr', 'Hang' => 'hang', 'Hani' => 'hani',
            'Hira', 'Kana' => 'kana', 'Bopo' => 'bopo', 'Ethi' => 'ethi',
            'Cher' => 'cher', 'Cans' => 'cans', 'Ogam' => 'ogam', 'Runr' => 'runr',
            'Mong' => 'mong', 'Syrc' => 'syrc', 'Thaa' => 'thaa', 'Nkoo' => 'nko ',
            'Tfng' => 'tfng', 'Vaii' => 'vai ', 'Java' => 'java', 'Bali' => 'bali',
            'Sund' => 'sund', 'Tglg' => 'tglg', 'Hano' => 'hano', 'Buhd' => 'buhd',
            'Tagb' => 'tagb', 'Bugi' => 'bugi', 'Copt' => 'copt', 'Glag' => 'glag',
            'Goth' => 'goth', 'Ital' => 'ital', 'Phnx' => 'phnx', 'Ugar' => 'ugar',
            'Xpeo' => 'xpeo', 'Xsux' => 'xsux', 'Egyp' => 'egyp', 'Brah' => 'brah',
            'Khar' => 'khar', 'Adlm' => 'adlm', 'Osge' => 'osge',
            default => strtolower($iso),
        };

        $out = [];
        if (! is_null($v2)) {
            $out[] = $v2;
        }
        $out[] = $v1;
        $out[] = 'DFLT';

        return $out;
    }

    private static function otLangTag(string $bcp47): ?string
    {
        if ($bcp47 === '') {
            return null;
        }
        $lower = strtolower($bcp47);
        $sep = strcspn($lower, '-_');
        $primary = substr($lower, 0, $sep);
        $rest = $sep < strlen($lower) ? substr($lower, $sep + 1) : '';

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
            'en' => 'ENG ', 'de' => 'DEU ', 'fr' => 'FRA ', 'es' => 'ESP ',
            'pt' => 'PTG ', 'it' => 'ITA ', 'nl' => 'NLD ', 'pl' => 'PLK ',
            'cs' => 'CSY ', 'sk' => 'SKY ', 'hu' => 'HUN ', 'ro' => 'ROM ',
            'bg' => 'BGR ', 'ru' => 'RUS ', 'uk' => 'UKR ', 'sr' => 'SRB ',
            'hr' => 'HRV ', 'sl' => 'SLV ', 'el' => 'ELL ', 'tr' => 'TRK ',
            'az' => 'AZE ', 'sv' => 'SVE ', 'no', 'nb' => 'NOR ', 'nn' => 'NYN ',
            'da' => 'DAN ', 'fi' => 'FIN ', 'is' => 'ISL ', 'et' => 'ETI ',
            'lv' => 'LVI ', 'lt' => 'LTH ', 'ca' => 'CAT ', 'eu' => 'EUQ ',
            'vi' => 'VIT ', 'th' => 'THA ', 'ja' => 'JAN ', 'ko' => 'KOR ',
            'ar' => 'ARA ', 'fa' => 'FAR ', 'ur' => 'URD ', 'he', 'iw' => 'IWR ',
            'hi' => 'HIN ', 'mr' => 'MAR ', 'ne' => 'NEP ', 'sa' => 'SAN ',
            'bn' => 'BEN ', 'pa' => 'PAN ', 'gu' => 'GUJ ', 'or' => 'ORI ',
            'ta' => 'TAM ', 'te' => 'TEL ', 'kn' => 'KAN ', 'ml' => 'MAL ',
            'si' => 'SIN ', 'my' => 'BRM ', 'km' => 'KHM ', 'lo' => 'LAO ',
            'bo' => 'TIB ', 'ka' => 'KAT ', 'hy' => 'HYE ', 'am' => 'AMH ',
            'id' => 'IND ', 'ms' => 'MLY ', 'tl' => 'TGL ', 'sw' => 'SWK ',
            default => null,
        };
    }
}
