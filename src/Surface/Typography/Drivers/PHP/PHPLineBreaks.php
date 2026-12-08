<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;

/**
 * Line breaking: the rules of UAX #14 in their order, LB2 to LB31, at the Unicode version of PHPUnicodeTables, with no
 * tailoring, each at the place between two units of rule LB9. The units lie in FFI memory, read where they lie, and each
 * break is written where it goes.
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

    /** uint32_t[]: the byte each unit's last code point ends at. */
    private readonly CData $lasts;

    /** uint32_t[]: each unit's first code point; U+0041 for a unit of rule LB10. */
    private readonly CData $cps;

    /** uint8_t[]: each unit's number in PHPUnicodeTables::LINE_CLASSES. */
    private readonly CData $kinds;

    /** uint8_t[]: 1 for a unit whose last code point is a zero width joiner (LB8a). */
    private readonly CData $joined;

    /** How many units the text has. */
    private readonly int $count;

    /**
     * Writes one byte for each byte of UTF-8 text: a break between two code points at the last byte of the first, NONE at
     * every other byte of a code point, and MUST at the text's last byte (rule LB3). The text must be UTF-8.
     */
    public static function write(string $text, CData $out): void
    {
        if ($text === '') {
            return;
        }
        FFI::memset($out, self::NONE, strlen($text));
        (new self($text))->breaks($out);
    }

    /**
     * Reads the units of rule LB9: a combining mark (CM) or zero width joiner (ZWJ) joins the unit before it, and takes
     * its class, unless that unit is BK, CR, LF, NL, SP or ZW; then it is a unit of its own, of class AL with the
     * properties of U+0041 (rule LB10), which later marks join.
     */
    private function __construct(string $text)
    {
        $length = strlen($text);
        $lasts = PHPMemory::owned('uint32_t', $length);
        $cps = PHPMemory::owned('uint32_t', $length);
        $kinds = PHPMemory::owned('uint8_t', $length);
        $joined = PHPMemory::owned('uint8_t', $length);
        $table = PHPClasses::lines();
        $count = 0;
        for ($at = 0; $at < $length;) {
            $cp = PHPSegments::take($text, $at);
            $kind = $table[$cp];
            $class = PHPUnicodeTables::LINE_CLASSES[$kind][0];
            if ($class === 'CM' || $class === 'ZWJ') {
                if ($count > 0) {
                    $base = PHPUnicodeTables::LINE_CLASSES[$kinds[$count - 1]][0];
                    if (! isset(self::HARD[$base]) && $base !== 'SP' && $base !== 'ZW') {
                        $lasts[$count - 1] = $at - 1;
                        $joined[$count - 1] = $class === 'ZWJ' ? 1 : 0;

                        continue;
                    }
                }
                $cp = 0x41;
                $kind = 0;
            }
            $lasts[$count] = $at - 1;
            $cps[$count] = $cp;
            $kinds[$count] = $kind;
            $joined[$count] = $class === 'ZWJ' ? 1 : 0;
            $count++;
        }
        $this->lasts = $lasts;
        $this->cps = $cps;
        $this->kinds = $kinds;
        $this->joined = $joined;
        $this->count = $count;
    }

    private function breaks(CData $out): void
    {
        $first = $this->class(0);
        $spaces = $first === 'SP' ? -1 : 0;
        $regional = $first === 'RI';
        $numeric = $first === 'NU';
        $closed = false;
        for ($k = 1; $k < $this->count; $k++) {
            $out[$this->lasts[$k - 1]] = $this->before($k, $spaces, $regional, $numeric, $closed);
            $c = $this->class($k);
            $closed = ($c === 'CL' || $c === 'CP') && $numeric;
            $numeric = $c === 'NU' || (($c === 'SY' || $c === 'IS') && $numeric);
            $regional = $c === 'RI' && ! $regional;
            if ($c !== 'SP') {
                $spaces = $k;
            }
        }
        // LB3: always break at the end of text.
        $out[$this->lasts[$this->count - 1]] = self::MUST;
    }

    /** A unit's Line_Break class. */
    private function class(int $k): string
    {
        return PHPUnicodeTables::LINE_CLASSES[$this->kinds[$k]][0];
    }

    /** Whether a unit has an LB_ flag. */
    private function has(int $k, int $flag): bool
    {
        return (PHPUnicodeTables::LINE_CLASSES[$this->kinds[$k]][1] & $flag) !== 0;
    }

    /** Whether a unit is AK, AS or U+25CC DOTTED CIRCLE: the [◌] of rule LB28a is that one character. */
    private function aksara(int $k): bool
    {
        $class = $this->class($k);

        return $class === 'AK' || $class === 'AS' || $this->cps[$k] === 0x25CC;
    }

    /** Whether a unit is $EastAsian of rules LB19a and LB30: East_Asian_Width F, W or H. */
    private function eastAsian(int $k): bool
    {
        return $this->has($k, PHPUnicodeTables::LB_EAST_ASIAN);
    }

    /**
     * What the place before unit $k is (rules LB4 to LB31), given what came before it.
     *
     * @param int $p the last unit before it that is no space; -1 for none
     * @param bool $regional whether an odd number of regional indicators end there
     * @param bool $numeric whether a number ends there, by rule LB25
     * @param bool $closed whether a number and its closing punctuation do
     */
    private function before(int $k, int $p, bool $regional, bool $numeric, bool $closed): int
    {
        $count = $this->count;
        $a = $this->class($k - 1);
        $b = $this->class($k);
        $pc = $p < 0 ? '' : $this->class($p);
        $next = $k + 1 < $count ? $this->class($k + 1) : '';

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
        if ($this->joined[$k - 1] === 1) {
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
        if ($pc === 'QU' && $this->has($p, PHPUnicodeTables::LB_INITIAL)
            && ($p === 0 || in_array($this->class($p - 1), ['BK', 'CR', 'LF', 'NL', 'OP', 'QU', 'GL', 'SP', 'ZW'], true))) {
            return self::NONE;
        }
        // LB15b: × [\p{Pf}&QU] (SP | GL | WJ | CL | QU | CP | EX | IS | SY | BK | CR | LF | NL | ZW | eot).
        if ($b === 'QU' && $this->has($k, PHPUnicodeTables::LB_FINAL)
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
        if (($b === 'QU' && ! $this->has($k, PHPUnicodeTables::LB_INITIAL)) || ($a === 'QU' && ! $this->has($k - 1, PHPUnicodeTables::LB_FINAL))) {
            return self::NONE;
        }
        // LB19a: quotation marks not between East Asian characters.
        if ($b === 'QU' && (! $this->eastAsian($k - 1) || $k + 1 === $count || ! $this->eastAsian($k + 1))) {
            return self::NONE;
        }
        if ($a === 'QU' && (! $this->eastAsian($k) || $k === 1 || ! $this->eastAsian($k - 2))) {
            return self::NONE;
        }
        // LB20: ÷ CB, CB ÷.
        if ($a === 'CB' || $b === 'CB') {
            return self::MAY;
        }
        // LB20a: (sot | BK | CR | LF | NL | SP | ZW | CB | GL) (HY | HH) × (AL | HL).
        if (isset(self::HYPHEN[$a]) && isset(self::ALPHA[$b])
            && ($k === 1 || in_array($this->class($k - 2), ['BK', 'CR', 'LF', 'NL', 'SP', 'ZW', 'CB', 'GL'], true))) {
            return self::NONE;
        }
        // LB21: × BA, × HH, × HY, × NS, BB ×.
        if ($b === 'BA' || isset(self::HYPHEN[$b]) || $b === 'NS' || $a === 'BB') {
            return self::NONE;
        }
        // LB21a: HL (HY | HH) × [^HL]. LB21b: SY × HL. LB22: × IN.
        if ($k >= 2 && $this->class($k - 2) === 'HL' && isset(self::HYPHEN[$a]) && $b !== 'HL') {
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
        if (isset(self::AFFIX[$b]) && ($numeric || $closed)) {
            return self::NONE;
        }
        if (isset(self::AFFIX[$a]) && $b === 'OP'
            && ($next === 'NU' || ($next === 'IS' && $k + 2 < $count && $this->class($k + 2) === 'NU'))) {
            return self::NONE;
        }
        if ($b === 'NU' && (isset(self::AFFIX[$a]) || $a === 'HY' || $a === 'IS' || $numeric)) {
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
        if (($a === 'AP' && $this->aksara($k))
            || ($this->aksara($k - 1) && ($b === 'VF' || $b === 'VI'))
            || ($k >= 2 && $this->aksara($k - 2) && $a === 'VI' && ($b === 'AK' || $this->cps[$k] === 0x25CC))
            || ($this->aksara($k - 1) && $this->aksara($k) && $next === 'VF')) {
            return self::NONE;
        }
        // LB29: IS × (AL | HL).
        if ($a === 'IS' && isset(self::ALPHA[$b])) {
            return self::NONE;
        }
        // LB30: (AL | HL | NU) × [OP - $EastAsian], [CP - $EastAsian] × (AL | HL | NU).
        if (((isset(self::ALPHA[$a]) || $a === 'NU') && $b === 'OP' && ! $this->eastAsian($k))
            || ($a === 'CP' && ! $this->eastAsian($k - 1) && (isset(self::ALPHA[$b]) || $b === 'NU'))) {
            return self::NONE;
        }
        // LB30a: no break inside a pair of regional indicators.
        if ($a === 'RI' && $b === 'RI' && $regional) {
            return self::NONE;
        }
        // LB30b: EB × EM, [\p{Extended_Pictographic}&\p{Cn}] × EM.
        if ($b === 'EM' && ($a === 'EB' || $this->has($k - 1, PHPUnicodeTables::LB_PICTOGRAPHIC_UNASSIGNED))) {
            return self::NONE;
        }

        // LB31.
        return self::MAY;
    }
}
