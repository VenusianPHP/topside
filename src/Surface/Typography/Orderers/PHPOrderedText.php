<?php

namespace Surface\Typography\Orderers;

use FFI\CData;
use Surface\Contracts\Typography\OrderedText;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\PHP\PHPBidi;
use Surface\Typography\Drivers\PHP\PHPMemory;
use Surface\Typography\Drivers\PHP\PHPSegments;

/**
 * A paragraph as the php text orderer worked it out once, in FFI memory: each character's first byte, Bidi_Class and level,
 * the paragraphs rule P1 splits the text into, each after a paragraph separator, a carriage return and the line feed
 * after it being one, and its script runs. A stretch is inside one paragraph. A stretch's or a run's direction is its
 * level's: odd is right to left.
 */
final class PHPOrderedText implements OrderedText
{
    /** uint32_t: each character's first byte, then the text's length. */
    private readonly CData $starts;

    /** uint8_t: each character's PHPBidi::number(). */
    private readonly CData $classes;

    /** uint8_t: each character's level. */
    private readonly CData $levels;

    private readonly int $count;

    /** @var list<int> each paragraph's first character, then the character count */
    private array $paragraphs = [0];

    /** @var list<array{int, int, string}> */
    private array $scripts;

    /** @var list<array{int, int, TextDirection, string}>|null */
    private ?array $stretches = null;

    /** @param int $base The paragraph level, 0 or 1. The text is UTF-8. */
    public function __construct(private readonly string $text, private readonly int $base)
    {
        $length = strlen($text);
        $cps = PHPMemory::owned('uint32_t', $length);
        $this->starts = PHPMemory::owned('uint32_t', $length + 1);
        $this->classes = PHPMemory::owned('uint8_t', $length);
        $this->levels = PHPMemory::owned('uint8_t', $length);
        $count = 0;
        for ($at = 0; $at < $length; $count++) {
            $this->starts[$count] = $at;
            $cp = PHPSegments::take($text, $at);
            $class = PHPBidi::number($cp);
            $cps[$count] = $cp;
            $this->classes[$count] = $class;
            // P1: a paragraph ends after each paragraph separator, a carriage return and the line feed after it being one.
            if (PHPBidi::separates($class) && $at < $length && ! ($cp === 0x0D && $text[$at] === "\n")) {
                $this->paragraphs[] = $count + 1;
            }
        }
        $this->starts[$count] = $length;
        $this->count = $count;
        if ($count > 0) {
            $this->paragraphs[] = $count;
        }
        for ($p = 0; $p + 1 < count($this->paragraphs); $p++) {
            $first = $this->paragraphs[$p];
            PHPBidi::levels($cps + $first, $this->classes + $first, $this->levels + $first, $this->paragraphs[$p + 1] - $first, $base);
        }
        $this->scripts = PHPBidi::scriptRuns($cps, $count);
    }

    public function stretches(): array
    {
        if (! is_null($this->stretches)) {
            return $this->stretches;
        }
        $stretches = [];
        $count = $this->count;
        $s = 0;
        $p = 0;
        for ($i = 0; $i < $count;) {
            while ($s < count($this->scripts) && $this->scripts[$s][1] <= $i) {
                $s++;
            }
            while ($p + 1 < count($this->paragraphs) && $this->paragraphs[$p + 1] <= $i) {
                $p++;
            }
            $end = $i + 1;
            while ($end < $count && $end < $this->scripts[$s][1] && $end < $this->paragraphs[$p + 1] && $this->levels[$end] === $this->levels[$i]) {
                $end++;
            }
            $stretches[] = [$this->starts[$i], $this->starts[$end], self::direction($this->levels[$i]), $this->scripts[$s][2]];
            $i = $end;
        }

        return $this->stretches = $stretches;
    }

    /** @throws TypographyException When the bytes are not a range of the paragraph, or either end is inside a character. */
    public function line(int $from, int $to): array
    {
        LineRange::check($this->text, $from, $to);
        $first = $this->character($from);
        $last = $this->character($to);
        $line = [];
        for ($p = 0; $p + 1 < count($this->paragraphs); $p++) {
            $start = max($this->paragraphs[$p], $first);
            $end = min($this->paragraphs[$p + 1], $last);
            if ($start >= $end) {
                continue;
            }
            $levels = PHPBidi::lineLevels($this->classes, $this->levels, $start, $end, $this->base);
            $runs = [];
            for ($i = $start; $i < $end;) {
                $stop = $i + 1;
                while ($stop < $end && $levels[$stop - $start] === $levels[$i - $start]) {
                    $stop++;
                }
                $runs[] = [$this->starts[$i], $this->starts[$stop], $levels[$i - $start]];
                $i = $stop;
            }
            foreach (PHPBidi::reorder(array_column($runs, 2)) as $r) {
                $line[] = [$runs[$r][0], $runs[$r][1], self::direction($runs[$r][2])];
            }
        }

        return $line;
    }

    /** The character that starts at a byte, or the count of them all at the text's end. */
    private function character(int $byte): int
    {
        $low = 0;
        $high = $this->count;
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($this->starts[$middle] < $byte) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low;
    }

    private static function direction(int $level): TextDirection
    {
        return ($level & 1) === 1 ? TextDirection::RIGHT_TO_LEFT : TextDirection::LEFT_TO_RIGHT;
    }
}
