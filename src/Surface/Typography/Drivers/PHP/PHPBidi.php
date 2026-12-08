<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;

/**
 * The bidirectional algorithm of UAX #9, rules X1 to L2, at the Unicode version of PHPUnicodeTables, with no
 * higher-level protocol, over code points; and script runs. Its code points, classes and levels lie in FFI memory.
 */
final class PHPBidi
{
    /** The number of no Bidi_Class. */
    private const int NONE = 0;

    private const int L = 1;

    private const int R = 2;

    private const int AL = 3;

    private const int EN = 4;

    private const int ES = 5;

    private const int ET = 6;

    private const int AN = 7;

    private const int CS = 8;

    private const int NSM = 9;

    private const int BN = 10;

    private const int B = 11;

    private const int S = 12;

    private const int WS = 13;

    private const int ON = 14;

    private const int LRE = 15;

    private const int LRO = 16;

    private const int RLE = 17;

    private const int RLO = 18;

    private const int PDF = 19;

    private const int LRI = 20;

    private const int RLI = 21;

    private const int FSI = 22;

    private const int PDI = 23;

    /** Each Bidi_Class's number, by its short name. */
    private const array NUMBERS = [
        'L' => self::L, 'R' => self::R, 'AL' => self::AL, 'EN' => self::EN, 'ES' => self::ES, 'ET' => self::ET, 'AN' => self::AN, 'CS' => self::CS, 'NSM' => self::NSM, 'BN' => self::BN, 'B' => self::B, 'S' => self::S,
        'WS' => self::WS, 'ON' => self::ON, 'LRE' => self::LRE, 'LRO' => self::LRO, 'RLE' => self::RLE, 'RLO' => self::RLO, 'PDF' => self::PDF, 'LRI' => self::LRI, 'RLI' => self::RLI, 'FSI' => self::FSI, 'PDI' => self::PDI,
    ];

    /** The deepest embedding level rules X1 to X8 make: max_depth. */
    private const int MAX_DEPTH = 125;

    /** The deepest stack of brackets rule BD16 keeps, and of brackets a script run keeps. */
    private const int BRACKETS_MAX = 63;

    private const array REMOVED = [self::BN => true, self::LRE => true, self::RLE => true, self::LRO => true, self::RLO => true, self::PDF => true];

    private const array INITIATOR = [self::LRI => true, self::RLI => true, self::FSI => true];

    private const array NEUTRAL = [self::B => true, self::S => true, self::WS => true, self::ON => true, self::LRI => true, self::RLI => true, self::FSI => true, self::PDI => true];

    /** The number of a code point's Bidi_Class. */
    public static function number(int $cp): int
    {
        return self::NUMBERS[PHPUnicodeTables::bidiClass($cp)];
    }

    /** Whether the class is B, a paragraph separator's. */
    public static function separates(int $class): bool
    {
        return $class === self::B;
    }

    /**
     * One paragraph's embedding levels (rules X1 to I2) for its code points and their Bidi_Classes, at the paragraph
     * level $base, 0 or 1. A code point rule X9 removes takes the level of the code point before it that is not
     * removed, else of the first after it that is not, else $base.
     *
     * @param CData $cps uint32_t, $n of them
     * @param CData $classes uint8_t, each number() of a code point
     * @param CData $levels uint8_t, $n of them, written here
     */
    public static function levels(CData $cps, CData $classes, CData $levels, int $n, int $base): void
    {
        if ($n === 0) {
            return;
        }
        // BD9: each isolate initiator's matching PDI, and each PDI's initiator.
        $match = self::none($n);
        $open = [];
        for ($i = 0; $i < $n; $i++) {
            if (isset(self::INITIATOR[$classes[$i]])) {
                $open[] = $i;
            } elseif ($classes[$i] === self::PDI && $open !== []) {
                $initiator = array_pop($open);
                $match[$initiator] = $i;
                $match[$i] = $initiator;
            }
        }
        $types = PHPMemory::owned('uint8_t', $n);
        FFI::memcpy($types, $classes, $n);
        self::explicit($classes, $match, $types, $levels, $n, $base);
        // The embedding levels X10 compares, before any sequence's I1 and I2 raise them.
        $embedding = PHPMemory::owned('uint8_t', $n);
        FFI::memcpy($embedding, $levels, $n);

        // X9, X10: the code points kept, their level runs, and the runs joined across isolates.
        $kept = PHPMemory::owned('int32_t', $n);
        $position = self::none($n);
        $keptCount = 0;
        for ($i = 0; $i < $n; $i++) {
            if (! isset(self::REMOVED[$classes[$i]])) {
                $position[$i] = $keptCount;
                $kept[$keptCount++] = $i;
            }
        }
        $runFirst = PHPMemory::owned('int32_t', $n);
        $runLast = PHPMemory::owned('int32_t', $n);
        $runAt = self::none($n);
        $runs = 0;
        for ($j = 0; $j < $keptCount; $j++) {
            if ($j === 0 || $embedding[$kept[$j]] !== $embedding[$kept[$j - 1]]) {
                $runAt[$j] = $runs;
                $runFirst[$runs++] = $j;
            }
            $runLast[$runs - 1] = $j;
        }
        $next = self::none($n);
        $continued = PHPMemory::owned('uint8_t', $n);
        for ($r = 0; $r < $runs; $r++) {
            $last = $kept[$runLast[$r]];
            if (isset(self::INITIATOR[$classes[$last]]) && $match[$last] >= 0 && $position[$match[$last]] >= 0) {
                $s = $runAt[$position[$match[$last]]];
                if ($s > $r) {
                    $next[$r] = $s;
                    $continued[$s] = 1;
                }
            }
        }
        $seq = PHPMemory::owned('int32_t', $n);
        $pairs = PHPMemory::owned('int32_t', $n);
        for ($r = 0; $r < $runs; $r++) {
            if ($continued[$r] === 1) {
                continue;
            }
            $k = 0;
            for ($q = $r; $q >= 0; $q = $next[$q]) {
                for ($j = $runFirst[$q]; $j <= $runLast[$q]; $j++) {
                    $seq[$k++] = $kept[$j];
                }
            }
            $first = $seq[0];
            $last = $seq[$k - 1];
            $level = $embedding[$first];
            $before = $position[$first];
            $other = $before === 0 ? $base : $embedding[$kept[$before - 1]];
            $sos = (max($level, $other) & 1) ? self::R : self::L;
            $after = $position[$last] + 1;
            $other = ($after >= $keptCount || isset(self::INITIATOR[$classes[$last]])) ? $base : $embedding[$kept[$after]];
            $eos = (max($level, $other) & 1) ? self::R : self::L;
            self::resolve($cps, $classes, $types, $levels, $seq, $k, $pairs, $level, $sos, $eos);
        }

        // A code point X9 removed: the level of the one kept before it, else after it, else the paragraph's.
        $lastKept = -1;
        for ($i = 0; $i < $n; $i++) {
            if ($position[$i] >= 0) {
                $lastKept = $i;
            } elseif ($lastKept >= 0) {
                $levels[$i] = $levels[$lastKept];
            } else {
                $j = $i + 1;
                while ($j < $n && $position[$j] < 0) {
                    $j++;
                }
                $levels[$i] = $j < $n ? $levels[$j] : $base;
            }
        }
    }

    /** int32_t, $count of them, each -1. */
    private static function none(int $count): CData
    {
        $numbers = PHPMemory::owned('int32_t', $count);
        FFI::memset($numbers, 0xFF, 4 * $count);

        return $numbers;
    }

    /**
     * The levels of a line, code points $from up to $to of a paragraph, with rule L1 applied: a segment or paragraph
     * separator, and every whitespace, isolate formatting character or code point rule X9 removes before one or at the
     * line's end, takes the paragraph level.
     *
     * @return CData uint8_t, one for each code point of the line
     */
    public static function lineLevels(CData $classes, CData $levels, int $from, int $to, int $base): CData
    {
        $out = PHPMemory::owned('uint8_t', $to - $from);
        $reset = true;
        for ($i = $to - 1; $i >= $from; $i--) {
            $c = $classes[$i];
            if ($c === self::S || $c === self::B) {
                $out[$i - $from] = $base;
                $reset = true;
            } elseif ($reset && ($c === self::WS || isset(self::INITIATOR[$c]) || $c === self::PDI || isset(self::REMOVED[$c]))) {
                $out[$i - $from] = $base;
            } else {
                $out[$i - $from] = $levels[$i];
                $reset = false;
            }
        }

        return $out;
    }

    /**
     * Rule L2 over runs, each of one level, in the order of the text: each run's index, drawn first to drawn last,
     * found by reversing every longest sequence of runs at or above each level from the highest down to the lowest odd.
     *
     * @param list<int> $runLevels
     * @return list<int>
     */
    public static function reorder(array $runLevels): array
    {
        $count = count($runLevels);
        $order = range(0, $count - 1);
        if ($count === 0) {
            return [];
        }
        $highest = max($runLevels);
        $odd = array_filter($runLevels, static fn (int $level): bool => ($level & 1) === 1);
        $lowestOdd = $odd === [] ? 256 : min($odd);
        for ($level = $highest; $level >= $lowestOdd; $level--) {
            for ($r = 0; $r < $count;) {
                if ($runLevels[$order[$r]] < $level) {
                    $r++;

                    continue;
                }
                $end = $r;
                while ($end < $count && $runLevels[$order[$end]] >= $level) {
                    $end++;
                }
                array_splice($order, $r, $end - $r, array_reverse(array_slice($order, $r, $end - $r)));
                $r = $end;
            }
        }

        return $order;
    }

    /**
     * The script runs of code points, each [first, after the last, ISO 15924 code], by Script_Extensions. A run starts
     * as Zyyy; a code point whose set is Zyyy or Zinh joins it, as does a combining mark (Mn, Mc or Me) once the run has
     * a script. A run of Zyyy takes any other code point's set; another run keeps the scripts its set shares with the
     * code point's, and where they share none, a new run starts with the code point's set. A run's script is the first
     * of its set. A closing bracket joins the run its opening bracket was in, or takes that run's script when it ended.
     *
     * @param CData $cps uint32_t, $n of them
     * @return list<array{int, int, string}>
     */
    public static function scriptRuns(CData $cps, int $n): array
    {
        if ($n === 0) {
            return [];
        }
        $runs = [];
        $stack = [];
        $from = 0;
        $set = ['Zyyy'];
        for ($i = 0; $i < $n; $i++) {
            $bracket = PHPUnicodeTables::bracket($cps[$i]);
            $own = PHPUnicodeTables::scriptExtensions($cps[$i]);
            $joins = false;
            if (! is_null($bracket) && ! $bracket[1]) {
                $self = self::canonical($cps[$i]);
                for ($s = count($stack) - 1; $s >= 0; $s--) {
                    if ($stack[$s][0] === $self) {
                        // The script of the run its opening bracket was in: this run's own, or an earlier one's as it ended.
                        $joins = $stack[$s][1] === count($runs);
                        $own = [$joins ? 'Zyyy' : $runs[$stack[$s][1]][2]];
                        $stack = array_slice($stack, 0, $s);

                        break;
                    }
                }
            }
            $common = $own === ['Zyyy'] || $own === ['Zinh'];
            $unresolved = $set === ['Zyyy'];
            if ($joins || $common || (! $unresolved && in_array(PHPUnicodeTables::generalCategory($cps[$i]), ['Mn', 'Mc', 'Me'], true))) {
                // joins the run
            } elseif ($unresolved) {
                $set = $own;
            } else {
                $kept = array_values(array_filter($set, static fn (string $script): bool => in_array($script, $own, true)));
                if ($kept !== []) {
                    $set = $kept;
                } else {
                    $runs[] = [$from, $i, $set[0]];
                    $from = $i;
                    $set = $own;
                }
            }
            if (! is_null($bracket) && $bracket[1] && count($stack) < self::BRACKETS_MAX) {
                $stack[] = [self::canonical($bracket[0]), count($runs)];
            }
        }
        $runs[] = [$from, $n, $set[0]];

        return $runs;
    }

    /**
     * Rules X1 to X8: writes each code point's embedding level, and over its type, its class so far, any override.
     */
    private static function explicit(CData $classes, CData $match, CData $types, CData $levels, int $n, int $base): void
    {
        $stack = [[$base, self::ON, false]];
        $overflowIsolates = $overflowEmbeddings = $validIsolates = 0;
        for ($i = 0; $i < $n; $i++) {
            $c = $classes[$i];
            [$top, $override, $isolate] = $stack[count($stack) - 1];
            switch ($c) {
                case self::RLE:
                case self::LRE:
                case self::RLO:
                case self::LRO:
                    $level = ($c === self::RLE || $c === self::RLO) ? (($top + 1) | 1) : (($top + 2) & ~1);
                    $levels[$i] = $top;
                    if ($level <= self::MAX_DEPTH && $overflowIsolates === 0 && $overflowEmbeddings === 0) {
                        $stack[] = [$level, $c === self::RLO ? self::R : ($c === self::LRO ? self::L : self::ON), false];
                    } elseif ($overflowIsolates === 0) {
                        $overflowEmbeddings++;
                    }
                    break;
                case self::RLI:
                case self::LRI:
                case self::FSI:
                    $rtl = $c === self::RLI
                        || ($c === self::FSI && self::firstStrongRtl($classes, $match, $i + 1, $match[$i] < 0 ? $n : $match[$i]));
                    $level = $rtl ? (($top + 1) | 1) : (($top + 2) & ~1);
                    $levels[$i] = $top;
                    if ($override !== self::ON) {
                        $types[$i] = $override;
                    }
                    if ($level <= self::MAX_DEPTH && $overflowIsolates === 0 && $overflowEmbeddings === 0) {
                        $validIsolates++;
                        $stack[] = [$level, self::ON, true];
                    } else {
                        $overflowIsolates++;
                    }
                    break;
                case self::PDI:
                    if ($overflowIsolates > 0) {
                        $overflowIsolates--;
                    } elseif ($validIsolates > 0) {
                        $overflowEmbeddings = 0;
                        while (! $stack[count($stack) - 1][2]) {
                            array_pop($stack);
                        }
                        array_pop($stack);
                        $validIsolates--;
                    }
                    [$top, $override] = $stack[count($stack) - 1];
                    $levels[$i] = $top;
                    if ($override !== self::ON) {
                        $types[$i] = $override;
                    }
                    break;
                case self::PDF:
                    if ($overflowIsolates > 0) {
                        // nothing
                    } elseif ($overflowEmbeddings > 0) {
                        $overflowEmbeddings--;
                    } elseif (! $isolate && count($stack) >= 2) {
                        array_pop($stack);
                    }
                    $levels[$i] = $stack[count($stack) - 1][0];
                    break;
                case self::B:
                    $levels[$i] = $base;
                    break;
                case self::BN:
                    $levels[$i] = $top;
                    break;
                default:
                    $levels[$i] = $top;
                    if ($override !== self::ON) {
                        $types[$i] = $override;
                    }
                    break;
            }
        }
    }

    /**
     * Rules P2 and P3 for the text after an FSI up to its matching PDI, or the paragraph's end: whether the first
     * strong character, passing over each isolate inside and what it holds, is R or AL.
     */
    private static function firstStrongRtl(CData $classes, CData $match, int $from, int $to): bool
    {
        for ($j = $from; $j < $to; $j++) {
            $c = $classes[$j];
            if ($c === self::L) {
                return false;
            }
            if ($c === self::R || $c === self::AL) {
                return true;
            }
            if (isset(self::INITIATOR[$c])) {
                if ($match[$j] < 0) {
                    return false;
                }
                $j = $match[$j];
            }
        }

        return false;
    }

    /** The strong direction a type counts as in rules N0 and N1: L, R for R, EN and AN, else none. */
    private static function strong(int $type): int
    {
        return $type === self::L ? self::L : (($type === self::R || $type === self::EN || $type === self::AN) ? self::R : self::NONE);
    }

    /** A bracket's code point with U+2329 and U+232A taken as their canonical equivalents U+3008 and U+3009. */
    private static function canonical(int $cp): int
    {
        return $cp === 0x2329 ? 0x3008 : ($cp === 0x232A ? 0x3009 : $cp);
    }

    /**
     * Rules W1 to I2 over one isolating run sequence: the positions $seq of its $k code points, its level, sos and eos.
     *
     * @param CData $pairs int32_t, room for $k: each opening bracket's closing one, among the sequence's positions
     */
    private static function resolve(CData $cps, CData $classes, CData $types, CData $levels, CData $seq, int $k, CData $pairs, int $level, int $sos, int $eos): void
    {
        $e = ($level & 1) ? self::R : self::L;

        // W1: a nonspacing mark takes the type before it; ON after an isolate initiator or PDI; sos first.
        for ($j = 0; $j < $k; $j++) {
            if ($types[$seq[$j]] === self::NSM) {
                $before = $j === 0 ? $sos : $types[$seq[$j - 1]];
                $types[$seq[$j]] = (isset(self::INITIATOR[$before]) || $before === self::PDI) ? self::ON : $before;
            }
        }
        // W2: EN is AN after AL, the last strong type before it. W3: AL is R.
        $strong = $sos;
        for ($j = 0; $j < $k; $j++) {
            $t = $types[$seq[$j]];
            if ($t === self::L || $t === self::R || $t === self::AL) {
                $strong = $t;
            } elseif ($t === self::EN && $strong === self::AL) {
                $types[$seq[$j]] = self::AN;
            }
        }
        for ($j = 0; $j < $k; $j++) {
            if ($types[$seq[$j]] === self::AL) {
                $types[$seq[$j]] = self::R;
            }
        }
        // W4: one ES between two EN is EN; one CS between two EN is EN, between two AN is AN.
        for ($j = 1; $j + 1 < $k; $j++) {
            $t = $types[$seq[$j]];
            $before = $types[$seq[$j - 1]];
            $after = $types[$seq[$j + 1]];
            if ($t === self::ES && $before === self::EN && $after === self::EN) {
                $types[$seq[$j]] = self::EN;
            } elseif ($t === self::CS && $before === $after && ($before === self::EN || $before === self::AN)) {
                $types[$seq[$j]] = $before;
            }
        }
        // W5: a sequence of ET next to EN is EN.
        for ($j = 0; $j < $k;) {
            if ($types[$seq[$j]] !== self::ET) {
                $j++;

                continue;
            }
            $end = $j;
            while ($end < $k && $types[$seq[$end]] === self::ET) {
                $end++;
            }
            if (($j > 0 && $types[$seq[$j - 1]] === self::EN) || ($end < $k && $types[$seq[$end]] === self::EN)) {
                for ($m = $j; $m < $end; $m++) {
                    $types[$seq[$m]] = self::EN;
                }
            }
            $j = $end;
        }
        // W6: ES, ET and CS left are ON. W7: EN is L after L, the last strong type before it.
        for ($j = 0; $j < $k; $j++) {
            $t = $types[$seq[$j]];
            if ($t === self::ES || $t === self::ET || $t === self::CS) {
                $types[$seq[$j]] = self::ON;
            }
        }
        $strong = $sos;
        for ($j = 0; $j < $k; $j++) {
            $t = $types[$seq[$j]];
            if ($t === self::L || $t === self::R) {
                $strong = $t;
            } elseif ($t === self::EN && $strong === self::L) {
                $types[$seq[$j]] = self::L;
            }
        }
        // BD16: the bracket pairs, among code points whose type is ON.
        FFI::memset($pairs, 0xFF, 4 * $k);
        $opens = [];
        for ($j = 0; $j < $k; $j++) {
            if ($types[$seq[$j]] !== self::ON) {
                continue;
            }
            $bracket = PHPUnicodeTables::bracket($cps[$seq[$j]]);
            if (is_null($bracket)) {
                continue;
            }
            if ($bracket[1]) {
                if (count($opens) === self::BRACKETS_MAX) {
                    break;
                }
                $opens[] = [self::canonical($bracket[0]), $j];
            } else {
                $self = self::canonical($cps[$seq[$j]]);
                for ($s = count($opens) - 1; $s >= 0; $s--) {
                    if ($opens[$s][0] === $self) {
                        $pairs[$opens[$s][1]] = $j;
                        $opens = array_slice($opens, 0, $s);

                        break;
                    }
                }
            }
        }
        // N0: each pair, in the order of their opening brackets, takes the embedding direction, or the opposite where its
        // inside and its context are that.
        for ($open = 0; $open < $k; $open++) {
            $close = $pairs[$open];
            if ($close < 0) {
                continue;
            }
            $same = $opposite = false;
            for ($j = $open + 1; $j < $close; $j++) {
                $d = self::strong($types[$seq[$j]]);
                if ($d === $e) {
                    $same = true;

                    break;
                }
                if ($d !== self::NONE) {
                    $opposite = true;
                }
            }
            if ($same) {
                $set = $e;
            } elseif ($opposite) {
                $context = $sos;
                for ($j = $open - 1; $j >= 0; $j--) {
                    $d = self::strong($types[$seq[$j]]);
                    if ($d !== self::NONE) {
                        $context = $d;

                        break;
                    }
                }
                $set = $context !== $e ? $context : $e;
            } else {
                continue;
            }
            $types[$seq[$open]] = $set;
            $types[$seq[$close]] = $set;
            for ($j = $open + 1; $j < $k && $classes[$seq[$j]] === self::NSM; $j++) {
                $types[$seq[$j]] = $set;
            }
            for ($j = $close + 1; $j < $k && $classes[$seq[$j]] === self::NSM; $j++) {
                $types[$seq[$j]] = $set;
            }
        }
        // N1, N2: neutrals between two of the same strong direction take it, the rest the embedding direction.
        for ($j = 0; $j < $k;) {
            if (! isset(self::NEUTRAL[$types[$seq[$j]]])) {
                $j++;

                continue;
            }
            $end = $j;
            while ($end < $k && isset(self::NEUTRAL[$types[$seq[$end]]])) {
                $end++;
            }
            $before = $j === 0 ? $sos : self::strong($types[$seq[$j - 1]]);
            $after = $end === $k ? $eos : self::strong($types[$seq[$end]]);
            for ($m = $j; $m < $end; $m++) {
                $types[$seq[$m]] = $before === $after ? $before : $e;
            }
            $j = $end;
        }
        // I1, I2.
        for ($j = 0; $j < $k; $j++) {
            $t = $types[$seq[$j]];
            if (($level & 1) === 0) {
                if ($t === self::R) {
                    $levels[$seq[$j]] = $level + 1;
                } elseif ($t === self::AN || $t === self::EN) {
                    $levels[$seq[$j]] = $level + 2;
                }
            } elseif ($t === self::L || $t === self::EN || $t === self::AN) {
                $levels[$seq[$j]] = $level + 1;
            }
        }
    }
}
