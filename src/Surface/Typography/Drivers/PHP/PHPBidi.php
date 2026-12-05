<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * The bidirectional algorithm of UAX #9, rules X1 to L2, at the Unicode version of PHPUnicodeTables, with no
 * higher-level protocol, over code points; and script runs. The same steps as the c text orderer, in PHP.
 */
final class PHPBidi
{
    /** The deepest embedding level rules X1 to X8 make: max_depth. */
    private const int MAX_DEPTH = 125;

    /** The deepest stack of brackets rule BD16 keeps, and of brackets a script run keeps. */
    private const int BRACKETS_MAX = 63;

    private const array REMOVED = ['BN' => true, 'LRE' => true, 'RLE' => true, 'LRO' => true, 'RLO' => true, 'PDF' => true];

    private const array INITIATOR = ['LRI' => true, 'RLI' => true, 'FSI' => true];

    private const array NEUTRAL = ['B' => true, 'S' => true, 'WS' => true, 'ON' => true, 'LRI' => true, 'RLI' => true, 'FSI' => true, 'PDI' => true];

    /**
     * One paragraph's embedding levels (rules X1 to I2) for its code points and their Bidi_Classes, at the paragraph
     * level $base, 0 or 1. A code point rule X9 removes takes the level of the code point before it that is not
     * removed, else of the first after it that is not, else $base.
     *
     * @param list<int>    $cps
     * @param list<string> $classes
     * @return list<int>
     */
    public static function levels(array $cps, array $classes, int $base): array
    {
        $n = count($cps);
        if ($n === 0) {
            return [];
        }
        // BD9: each isolate initiator's matching PDI, and each PDI's initiator.
        $match = array_fill(0, $n, -1);
        $open = [];
        for ($i = 0; $i < $n; $i++) {
            if (isset(self::INITIATOR[$classes[$i]])) {
                $open[] = $i;
            } elseif ($classes[$i] === 'PDI' && $open !== []) {
                $initiator = array_pop($open);
                $match[$initiator] = $i;
                $match[$i] = $initiator;
            }
        }
        [$types, $levels] = self::explicit($classes, $match, $n, $base);
        // The embedding levels X10 compares, before any sequence's I1 and I2 raise them.
        $embedding = $levels;

        // X9, X10: the code points kept, their level runs, and the runs joined across isolates.
        $kept = [];
        $position = array_fill(0, $n, -1);
        for ($i = 0; $i < $n; $i++) {
            if (! isset(self::REMOVED[$classes[$i]])) {
                $position[$i] = count($kept);
                $kept[] = $i;
            }
        }
        $runFirst = $runLast = [];
        foreach ($kept as $j => $i) {
            if ($j === 0 || $embedding[$i] !== $embedding[$kept[$j - 1]]) {
                $runFirst[] = $j;
            }
            $runLast[count($runFirst) - 1] = $j;
        }
        $runs = count($runFirst);
        $runAt = array_flip($runFirst);
        $next = array_fill(0, $runs, -1);
        $continued = array_fill(0, $runs, false);
        for ($r = 0; $r < $runs; $r++) {
            $last = $kept[$runLast[$r]];
            if (isset(self::INITIATOR[$classes[$last]]) && $match[$last] >= 0 && $position[$match[$last]] >= 0) {
                $s = $runAt[$position[$match[$last]]] ?? -1;
                if ($s > $r) {
                    $next[$r] = $s;
                    $continued[$s] = true;
                }
            }
        }
        for ($r = 0; $r < $runs; $r++) {
            if ($continued[$r]) {
                continue;
            }
            $seq = [];
            for ($q = $r; $q >= 0; $q = $next[$q]) {
                for ($j = $runFirst[$q]; $j <= $runLast[$q]; $j++) {
                    $seq[] = $kept[$j];
                }
            }
            $first = $seq[0];
            $last = $seq[count($seq) - 1];
            $level = $embedding[$first];
            $before = $position[$first];
            $other = $before === 0 ? $base : $embedding[$kept[$before - 1]];
            $sos = (max($level, $other) & 1) ? 'R' : 'L';
            $after = $position[$last] + 1;
            $other = ($after >= count($kept) || isset(self::INITIATOR[$classes[$last]])) ? $base : $embedding[$kept[$after]];
            $eos = (max($level, $other) & 1) ? 'R' : 'L';
            self::resolve($cps, $classes, $types, $levels, $seq, $level, $sos, $eos);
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

        return $levels;
    }

    /**
     * The levels of a line, code points $from up to $to of a paragraph, with rule L1 applied: a segment or paragraph
     * separator, and every whitespace, isolate formatting character or code point rule X9 removes before one or at the
     * line's end, takes the paragraph level.
     *
     * @param list<string> $classes
     * @param list<int>    $levels
     * @return list<int> one for each code point of the line
     */
    public static function lineLevels(array $classes, array $levels, int $from, int $to, int $base): array
    {
        $out = array_fill(0, $to - $from, 0);
        $reset = true;
        for ($i = $to - 1; $i >= $from; $i--) {
            $c = $classes[$i];
            if ($c === 'S' || $c === 'B') {
                $out[$i - $from] = $base;
                $reset = true;
            } elseif ($reset && ($c === 'WS' || isset(self::INITIATOR[$c]) || $c === 'PDI' || isset(self::REMOVED[$c]))) {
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
     * The script runs of code points, each [first, after the last, ISO 15924 code]: Zyyy and Zinh join the run; any
     * other script gives a run of Zyyy its script, joins a run of its own, and starts a run where the run has another;
     * a closing bracket takes the script its opening bracket recorded.
     *
     * @param list<int> $cps
     * @return list<array{int, int, string}>
     */
    public static function scriptRuns(array $cps): array
    {
        $n = count($cps);
        if ($n === 0) {
            return [];
        }
        $runs = [];
        $stack = [];
        $from = 0;
        $runDepth = 0;
        $run = 'Zyyy';
        for ($i = 0; $i < $n; $i++) {
            $bracket = PHPUnicodeTables::bracket($cps[$i]);
            $script = PHPUnicodeTables::script($cps[$i]);
            if (! is_null($bracket) && ! $bracket[1]) {
                $self = self::canonical($cps[$i]);
                for ($s = count($stack) - 1; $s >= 0; $s--) {
                    if ($stack[$s][0] === $self) {
                        $script = $stack[$s][1];
                        $stack = array_slice($stack, 0, $s);
                        $runDepth = min($runDepth, $s);

                        break;
                    }
                }
            }
            if ($script === 'Zyyy' || $script === 'Zinh') {
                // joins the run
            } elseif ($run === 'Zyyy') {
                $run = $script;
                for ($s = $runDepth; $s < count($stack); $s++) {
                    if ($stack[$s][1] === 'Zyyy') {
                        $stack[$s][1] = $script;
                    }
                }
            } elseif ($script !== $run) {
                $runs[] = [$from, $i, $run];
                $from = $i;
                $run = $script;
                $runDepth = count($stack);
            }
            if (! is_null($bracket) && $bracket[1] && count($stack) < self::BRACKETS_MAX) {
                $stack[] = [self::canonical($bracket[0]), $run];
            }
        }
        $runs[] = [$from, $n, $run];

        return $runs;
    }

    /**
     * Rules X1 to X8: each code point's type with any override applied, and its embedding level.
     *
     * @param list<string> $classes
     * @param list<int>    $match
     * @return array{list<string>, list<int>}
     */
    private static function explicit(array $classes, array $match, int $n, int $base): array
    {
        $stack = [[$base, 'ON', false]];
        $overflowIsolates = $overflowEmbeddings = $validIsolates = 0;
        $types = $classes;
        $levels = array_fill(0, $n, $base);
        for ($i = 0; $i < $n; $i++) {
            $c = $classes[$i];
            [$top, $override, $isolate] = $stack[count($stack) - 1];
            switch ($c) {
                case 'RLE':
                case 'LRE':
                case 'RLO':
                case 'LRO':
                    $level = ($c === 'RLE' || $c === 'RLO') ? (($top + 1) | 1) : (($top + 2) & ~1);
                    $levels[$i] = $top;
                    if ($level <= self::MAX_DEPTH && $overflowIsolates === 0 && $overflowEmbeddings === 0) {
                        $stack[] = [$level, $c === 'RLO' ? 'R' : ($c === 'LRO' ? 'L' : 'ON'), false];
                    } elseif ($overflowIsolates === 0) {
                        $overflowEmbeddings++;
                    }
                    break;
                case 'RLI':
                case 'LRI':
                case 'FSI':
                    $rtl = $c === 'RLI'
                        || ($c === 'FSI' && self::firstStrongRtl($classes, $match, $i + 1, $match[$i] < 0 ? $n : $match[$i]));
                    $level = $rtl ? (($top + 1) | 1) : (($top + 2) & ~1);
                    $levels[$i] = $top;
                    if ($override !== 'ON') {
                        $types[$i] = $override;
                    }
                    if ($level <= self::MAX_DEPTH && $overflowIsolates === 0 && $overflowEmbeddings === 0) {
                        $validIsolates++;
                        $stack[] = [$level, 'ON', true];
                    } else {
                        $overflowIsolates++;
                    }
                    break;
                case 'PDI':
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
                    if ($override !== 'ON') {
                        $types[$i] = $override;
                    }
                    break;
                case 'PDF':
                    if ($overflowIsolates > 0) {
                        // nothing
                    } elseif ($overflowEmbeddings > 0) {
                        $overflowEmbeddings--;
                    } elseif (! $isolate && count($stack) >= 2) {
                        array_pop($stack);
                    }
                    $levels[$i] = $stack[count($stack) - 1][0];
                    break;
                case 'B':
                    $levels[$i] = $base;
                    break;
                case 'BN':
                    $levels[$i] = $top;
                    break;
                default:
                    $levels[$i] = $top;
                    if ($override !== 'ON') {
                        $types[$i] = $override;
                    }
                    break;
            }
        }

        return [$types, $levels];
    }

    /**
     * Rules P2 and P3 for the text after an FSI up to its matching PDI, or the paragraph's end: whether the first
     * strong character, passing over each isolate inside and what it holds, is R or AL.
     *
     * @param list<string> $classes
     * @param list<int>    $match
     */
    private static function firstStrongRtl(array $classes, array $match, int $from, int $to): bool
    {
        for ($j = $from; $j < $to; $j++) {
            $c = $classes[$j];
            if ($c === 'L') {
                return false;
            }
            if ($c === 'R' || $c === 'AL') {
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

    /** The strong direction a type counts as in rules N0 and N1: L, R for R, EN and AN, else none (''). */
    private static function strong(string $type): string
    {
        return $type === 'L' ? 'L' : (($type === 'R' || $type === 'EN' || $type === 'AN') ? 'R' : '');
    }

    /** A bracket's code point with U+2329 and U+232A taken as their canonical equivalents U+3008 and U+3009. */
    private static function canonical(int $cp): int
    {
        return $cp === 0x2329 ? 0x3008 : ($cp === 0x232A ? 0x3009 : $cp);
    }

    /**
     * Rules W1 to I2 over one isolating run sequence: the positions $seq of its code points, its level, sos and eos.
     *
     * @param list<int>    $cps
     * @param list<string> $classes
     * @param list<string> $types
     * @param list<int>    $levels
     * @param list<int>    $seq
     */
    private static function resolve(array $cps, array $classes, array &$types, array &$levels, array $seq, int $level, string $sos, string $eos): void
    {
        $k = count($seq);
        $e = ($level & 1) ? 'R' : 'L';

        // W1: a nonspacing mark takes the type before it; ON after an isolate initiator or PDI; sos first.
        for ($j = 0; $j < $k; $j++) {
            if ($types[$seq[$j]] === 'NSM') {
                $before = $j === 0 ? $sos : $types[$seq[$j - 1]];
                $types[$seq[$j]] = (isset(self::INITIATOR[$before]) || $before === 'PDI') ? 'ON' : $before;
            }
        }
        // W2: EN is AN after AL, the last strong type before it. W3: AL is R.
        $strong = $sos;
        for ($j = 0; $j < $k; $j++) {
            $t = $types[$seq[$j]];
            if ($t === 'L' || $t === 'R' || $t === 'AL') {
                $strong = $t;
            } elseif ($t === 'EN' && $strong === 'AL') {
                $types[$seq[$j]] = 'AN';
            }
        }
        for ($j = 0; $j < $k; $j++) {
            if ($types[$seq[$j]] === 'AL') {
                $types[$seq[$j]] = 'R';
            }
        }
        // W4: one ES between two EN is EN; one CS between two EN is EN, between two AN is AN.
        for ($j = 1; $j + 1 < $k; $j++) {
            $t = $types[$seq[$j]];
            $before = $types[$seq[$j - 1]];
            $after = $types[$seq[$j + 1]];
            if ($t === 'ES' && $before === 'EN' && $after === 'EN') {
                $types[$seq[$j]] = 'EN';
            } elseif ($t === 'CS' && $before === $after && ($before === 'EN' || $before === 'AN')) {
                $types[$seq[$j]] = $before;
            }
        }
        // W5: a sequence of ET next to EN is EN.
        for ($j = 0; $j < $k;) {
            if ($types[$seq[$j]] !== 'ET') {
                $j++;

                continue;
            }
            $end = $j;
            while ($end < $k && $types[$seq[$end]] === 'ET') {
                $end++;
            }
            if (($j > 0 && $types[$seq[$j - 1]] === 'EN') || ($end < $k && $types[$seq[$end]] === 'EN')) {
                for ($m = $j; $m < $end; $m++) {
                    $types[$seq[$m]] = 'EN';
                }
            }
            $j = $end;
        }
        // W6: ES, ET and CS left are ON. W7: EN is L after L, the last strong type before it.
        for ($j = 0; $j < $k; $j++) {
            $t = $types[$seq[$j]];
            if ($t === 'ES' || $t === 'ET' || $t === 'CS') {
                $types[$seq[$j]] = 'ON';
            }
        }
        $strong = $sos;
        for ($j = 0; $j < $k; $j++) {
            $t = $types[$seq[$j]];
            if ($t === 'L' || $t === 'R') {
                $strong = $t;
            } elseif ($t === 'EN' && $strong === 'L') {
                $types[$seq[$j]] = 'L';
            }
        }
        // BD16: the bracket pairs, among code points whose type is ON.
        $pairs = [];
        $opens = [];
        for ($j = 0; $j < $k; $j++) {
            if ($types[$seq[$j]] !== 'ON') {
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
                        $pairs[] = [$opens[$s][1], $j];
                        $opens = array_slice($opens, 0, $s);

                        break;
                    }
                }
            }
        }
        // In the order of their opening brackets.
        usort($pairs, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        // N0: each pair takes the embedding direction, or the opposite where its inside and its context are that.
        foreach ($pairs as [$open, $close]) {
            $same = $opposite = false;
            for ($j = $open + 1; $j < $close; $j++) {
                $d = self::strong($types[$seq[$j]]);
                if ($d === $e) {
                    $same = true;

                    break;
                }
                if ($d !== '') {
                    $opposite = true;
                }
            }
            if ($same) {
                $set = $e;
            } elseif ($opposite) {
                $context = $sos;
                for ($j = $open - 1; $j >= 0; $j--) {
                    $d = self::strong($types[$seq[$j]]);
                    if ($d !== '') {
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
            for ($j = $open + 1; $j < $k && $classes[$seq[$j]] === 'NSM'; $j++) {
                $types[$seq[$j]] = $set;
            }
            for ($j = $close + 1; $j < $k && $classes[$seq[$j]] === 'NSM'; $j++) {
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
                if ($t === 'R') {
                    $levels[$seq[$j]] = $level + 1;
                } elseif ($t === 'AN' || $t === 'EN') {
                    $levels[$seq[$j]] = $level + 2;
                }
            } elseif ($t === 'L' || $t === 'EN' || $t === 'AN') {
                $levels[$seq[$j]] = $level + 1;
            }
        }
    }
}
