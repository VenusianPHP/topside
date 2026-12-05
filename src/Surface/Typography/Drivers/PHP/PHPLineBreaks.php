<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * Line breaking: the rules of UAX #14 in their order, LB2 to LB31, at the Unicode version of PHPUnicodeTables, with no
 * tailoring, each at the place between two units of rule LB9. The same steps as the c line breaker, in PHP.
 */
final class PHPLineBreaks
{
    /** What is written after a byte: no break, a break that may be taken, or one that must. */
    public const int NONE = 0;

    public const int MAY = 1;

    public const int MUST = 2;

    private const array HARD = ['BK' => true, 'CR' => true, 'LF' => true, 'NL' => true];

    private const array ALPHA = ['AL' => true, 'HL' => true];

    private const array HYPHEN = ['HY' => true, 'HH' => true];

    private const array CLOSE = ['CL' => true, 'CP' => true];

    private const array AFFIX = ['PR' => true, 'PO' => true];

    private const array JAMO = ['JL' => true, 'JV' => true, 'JT' => true, 'H2' => true, 'H3' => true];

    private const array IDEOGRAPHIC = ['ID' => true, 'EB' => true, 'EM' => true];

    /** A unit flag beside PHPUnicodeTables' LB_ flags: the unit's last code point is a zero width joiner (LB8a). */
    private const int JOINED = 0x80;

    /**
     * One byte for each byte of UTF-8 text: a break between two code points is written at the last byte of the first;
     * every other byte of a code point is NONE, and the text's last byte is MUST (rule LB3). The text must be UTF-8.
     */
    public static function of(string $text): string
    {
        $length = strlen($text);
        if ($length === 0) {
            return '';
        }
        $out = str_repeat(chr(self::NONE), $length);
        $units = self::units($text);
        $count = count($units);
        $state = [
            'before_spaces' => $units[0]['class'] === 'SP' ? -1 : 0,
            'regional' => $units[0]['class'] === 'RI' ? 1 : 0,
            'numeric' => $units[0]['class'] === 'NU',
            'numeric_closed' => false,
        ];
        for ($k = 1; $k < $count; $k++) {
            $c = $units[$k]['class'];
            $numeric = $c === 'NU' || (($c === 'SY' || $c === 'IS') && $state['numeric']);
            $out[$units[$k - 1]['last']] = chr(self::before($units, $count, $k, $state));
            $state['numeric_closed'] = ($c === 'CL' || $c === 'CP') && $state['numeric'];
            $state['numeric'] = $numeric;
            $state['regional'] = $c === 'RI' ? $state['regional'] + 1 : 0;
            if ($c !== 'SP') {
                $state['before_spaces'] = $k;
            }
        }
        // LB3: always break at the end of text.
        $out[$units[$count - 1]['last']] = chr(self::MUST);

        return $out;
    }

    /**
     * The units of rule LB9: a combining mark (CM) or zero width joiner (ZWJ) joins the unit before it, and takes its
     * class, unless that unit is BK, CR, LF, NL, SP or ZW; then it is a unit of its own, of class AL with the
     * properties of U+0041 (rule LB10), which later marks join.
     *
     * @return list<array{last: int, cp: int, class: string, flags: int}>
     */
    private static function units(string $text): array
    {
        $units = [];
        $length = strlen($text);
        $at = 0;
        while ($at < $length) {
            $b = ord($text[$at]);
            if ($b < 0x80) {
                $cp = $b;
                $at += 1;
            } elseif ($b < 0xE0) {
                $cp = (($b & 0x1F) << 6) | (ord($text[$at + 1]) & 0x3F);
                $at += 2;
            } elseif ($b < 0xF0) {
                $cp = (($b & 0x0F) << 12) | ((ord($text[$at + 1]) & 0x3F) << 6) | (ord($text[$at + 2]) & 0x3F);
                $at += 3;
            } else {
                $cp = (($b & 0x07) << 18) | ((ord($text[$at + 1]) & 0x3F) << 12)
                    | ((ord($text[$at + 2]) & 0x3F) << 6) | (ord($text[$at + 3]) & 0x3F);
                $at += 4;
            }
            [$class, $flags] = PHPUnicodeTables::lineBreak($cp);
            $joined = $class === 'ZWJ' ? self::JOINED : 0;
            if ($class === 'CM' || $class === 'ZWJ') {
                $last = count($units) - 1;
                if ($last >= 0 && ! isset(self::HARD[$units[$last]['class']]) && $units[$last]['class'] !== 'SP' && $units[$last]['class'] !== 'ZW') {
                    $units[$last]['last'] = $at - 1;
                    $units[$last]['flags'] = ($units[$last]['flags'] & ~self::JOINED) | $joined;

                    continue;
                }
                $cp = 0x41;
                $class = 'AL';
                $flags = 0;
            }
            $units[] = ['last' => $at - 1, 'cp' => $cp, 'class' => $class, 'flags' => $flags | $joined];
        }

        return $units;
    }

    /** Whether a unit is AK, AS or U+25CC DOTTED CIRCLE: the [◌] of rule LB28a is that one character. */
    private static function aksara(array $unit): bool
    {
        return $unit['class'] === 'AK' || $unit['class'] === 'AS' || $unit['cp'] === 0x25CC;
    }

    /** Whether a unit is $EastAsian of rules LB19a and LB30: East_Asian_Width F, W or H. */
    private static function eastAsian(array $unit): bool
    {
        return ($unit['flags'] & PHPUnicodeTables::LB_EAST_ASIAN) !== 0;
    }

    /**
     * What the place before unit k is (rules LB4 to LB31), given what came before it.
     *
     * @param list<array{last: int, cp: int, class: string, flags: int}> $units
     * @param array{before_spaces: int, regional: int, numeric: bool, numeric_closed: bool} $s
     */
    private static function before(array $units, int $count, int $k, array $s): int
    {
        $prev = $units[$k - 1];
        $cur = $units[$k];
        $a = $prev['class'];
        $b = $cur['class'];
        $p = $s['before_spaces'];
        $pc = $p < 0 ? '' : $units[$p]['class'];
        $next = $k + 1 < $count ? $units[$k + 1]['class'] : '';

        // LB4, LB5: mandatory breaks.
        if ($a === 'BK') {
            return self::MUST;
        }
        if ($a === 'CR' && $b === 'LF') {
            return self::NONE;
        }
        if ($a === 'CR' || $a === 'LF' || $a === 'NL') {
            return self::MUST;
        }
        // LB6, LB7.
        if (isset(self::HARD[$b]) || $b === 'SP' || $b === 'ZW') {
            return self::NONE;
        }
        // LB8: ZW SP* ÷.
        if ($pc === 'ZW') {
            return self::MAY;
        }
        // LB8a: ZWJ ×.
        if ($prev['flags'] & self::JOINED) {
            return self::NONE;
        }
        // LB11, LB12, LB12a.
        if ($a === 'WJ' || $b === 'WJ' || $a === 'GL') {
            return self::NONE;
        }
        if ($b === 'GL' && $a !== 'SP' && $a !== 'BA' && ! isset(self::HYPHEN[$a])) {
            return self::NONE;
        }
        // LB13, LB14.
        if (isset(self::CLOSE[$b]) || $b === 'EX' || $b === 'SY' || $pc === 'OP') {
            return self::NONE;
        }
        // LB15a: (sot | BK | CR | LF | NL | OP | QU | GL | SP | ZW) [\p{Pi}&QU] SP* ×.
        if ($pc === 'QU' && ($units[$p]['flags'] & PHPUnicodeTables::LB_INITIAL)
            && ($p === 0 || in_array($units[$p - 1]['class'], ['BK', 'CR', 'LF', 'NL', 'OP', 'QU', 'GL', 'SP', 'ZW'], true))) {
            return self::NONE;
        }
        // LB15b: × [\p{Pf}&QU] (SP | GL | WJ | CL | QU | CP | EX | IS | SY | BK | CR | LF | NL | ZW | eot).
        if ($b === 'QU' && ($cur['flags'] & PHPUnicodeTables::LB_FINAL)
            && ($k + 1 === $count || in_array($next, ['SP', 'GL', 'WJ', 'CL', 'CP', 'QU', 'EX', 'IS', 'SY', 'BK', 'CR', 'LF', 'NL', 'ZW'], true))) {
            return self::NONE;
        }
        // LB15c: SP ÷ IS NU. LB15d: × IS.
        if ($a === 'SP' && $b === 'IS' && $next === 'NU') {
            return self::MAY;
        }
        if ($b === 'IS') {
            return self::NONE;
        }
        // LB16: (CL | CP) SP* × NS. LB17: B2 SP* × B2.
        if (($pc === 'CL' || $pc === 'CP') && $b === 'NS') {
            return self::NONE;
        }
        if ($pc === 'B2' && $b === 'B2') {
            return self::NONE;
        }
        // LB18: SP ÷.
        if ($a === 'SP') {
            return self::MAY;
        }
        // LB19: × [QU - \p{Pi}], [QU - \p{Pf}] ×.
        if (($b === 'QU' && ! ($cur['flags'] & PHPUnicodeTables::LB_INITIAL)) || ($a === 'QU' && ! ($prev['flags'] & PHPUnicodeTables::LB_FINAL))) {
            return self::NONE;
        }
        // LB19a: quotation marks not between East Asian characters.
        if ($b === 'QU' && (! self::eastAsian($prev) || $k + 1 === $count || ! self::eastAsian($units[$k + 1]))) {
            return self::NONE;
        }
        if ($a === 'QU' && (! self::eastAsian($cur) || $k === 1 || ! self::eastAsian($units[$k - 2]))) {
            return self::NONE;
        }
        // LB20: ÷ CB, CB ÷.
        if ($a === 'CB' || $b === 'CB') {
            return self::MAY;
        }
        // LB20a: (sot | BK | CR | LF | NL | SP | ZW | CB | GL) (HY | HH) × (AL | HL).
        if (isset(self::HYPHEN[$a]) && isset(self::ALPHA[$b])
            && ($k === 1 || in_array($units[$k - 2]['class'], ['BK', 'CR', 'LF', 'NL', 'SP', 'ZW', 'CB', 'GL'], true))) {
            return self::NONE;
        }
        // LB21: × BA, × HH, × HY, × NS, BB ×.
        if ($b === 'BA' || isset(self::HYPHEN[$b]) || $b === 'NS' || $a === 'BB') {
            return self::NONE;
        }
        // LB21a: HL (HY | HH) × [^HL]. LB21b: SY × HL. LB22: × IN.
        if ($k >= 2 && $units[$k - 2]['class'] === 'HL' && isset(self::HYPHEN[$a]) && $b !== 'HL') {
            return self::NONE;
        }
        if (($a === 'SY' && $b === 'HL') || $b === 'IN') {
            return self::NONE;
        }
        // LB23, LB23a, LB24: letters, digits, ideographs and numeric affixes.
        if ((isset(self::ALPHA[$a]) && $b === 'NU') || ($a === 'NU' && isset(self::ALPHA[$b]))) {
            return self::NONE;
        }
        if (($a === 'PR' && isset(self::IDEOGRAPHIC[$b])) || (isset(self::IDEOGRAPHIC[$a]) && $b === 'PO')) {
            return self::NONE;
        }
        if ((isset(self::AFFIX[$a]) && isset(self::ALPHA[$b])) || (isset(self::ALPHA[$a]) && isset(self::AFFIX[$b]))) {
            return self::NONE;
        }
        // LB25: numbers.
        if (isset(self::AFFIX[$b]) && ($s['numeric'] || $s['numeric_closed'])) {
            return self::NONE;
        }
        if (isset(self::AFFIX[$a]) && $b === 'OP'
            && ($next === 'NU' || ($next === 'IS' && $k + 2 < $count && $units[$k + 2]['class'] === 'NU'))) {
            return self::NONE;
        }
        if ($b === 'NU' && (isset(self::AFFIX[$a]) || $a === 'HY' || $a === 'IS' || $s['numeric'])) {
            return self::NONE;
        }
        // LB26, LB27: Korean syllable blocks.
        if (($a === 'JL' && in_array($b, ['JL', 'JV', 'H2', 'H3'], true))
            || (($a === 'JV' || $a === 'H2') && ($b === 'JV' || $b === 'JT'))
            || (($a === 'JT' || $a === 'H3') && $b === 'JT')) {
            return self::NONE;
        }
        if ((isset(self::JAMO[$a]) && $b === 'PO') || ($a === 'PR' && isset(self::JAMO[$b]))) {
            return self::NONE;
        }
        // LB28: (AL | HL) × (AL | HL).
        if (isset(self::ALPHA[$a]) && isset(self::ALPHA[$b])) {
            return self::NONE;
        }
        // LB28a: the orthographic syllables of Brahmic scripts.
        if (($a === 'AP' && self::aksara($cur))
            || (self::aksara($prev) && ($b === 'VF' || $b === 'VI'))
            || ($k >= 2 && self::aksara($units[$k - 2]) && $a === 'VI' && ($b === 'AK' || $cur['cp'] === 0x25CC))
            || (self::aksara($prev) && self::aksara($cur) && $next === 'VF')) {
            return self::NONE;
        }
        // LB29: IS × (AL | HL).
        if ($a === 'IS' && isset(self::ALPHA[$b])) {
            return self::NONE;
        }
        // LB30: (AL | HL | NU) × [OP - $EastAsian], [CP - $EastAsian] × (AL | HL | NU).
        if (((isset(self::ALPHA[$a]) || $a === 'NU') && $b === 'OP' && ! self::eastAsian($cur))
            || ($a === 'CP' && ! self::eastAsian($prev) && (isset(self::ALPHA[$b]) || $b === 'NU'))) {
            return self::NONE;
        }
        // LB30a: no break inside a pair of regional indicators.
        if ($a === 'RI' && $b === 'RI' && $s['regional'] % 2 === 1) {
            return self::NONE;
        }
        // LB30b: EB × EM, [\p{Extended_Pictographic}&\p{Cn}] × EM.
        if ($b === 'EM' && ($a === 'EB' || ($prev['flags'] & PHPUnicodeTables::LB_PICTOGRAPHIC_UNASSIGNED))) {
            return self::NONE;
        }

        // LB31.
        return self::MAY;
    }
}
