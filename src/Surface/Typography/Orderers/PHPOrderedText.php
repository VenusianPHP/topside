<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\OrderedText;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\PHP\PHPBidi;
use Surface\Typography\Drivers\PHP\PHPUnicodeTables;

/**
 * A paragraph as the php text orderer worked it out once, in PHP: each character's first byte, Bidi_Class and level,
 * the paragraphs rule P1 splits the text into, each after a paragraph separator, and its script runs. A stretch's or
 * a run's direction is its level's: odd is right to left. The same steps as the c driver's.
 */
final class PHPOrderedText implements OrderedText
{
    /** @var list<int> each character's first byte, then the text's length */
    private array $starts = [];

    /** @var list<string> */
    private array $classes = [];

    /** @var list<int> */
    private array $levels = [];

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
        $cps = [];
        for ($at = 0; $at < $length;) {
            $this->starts[] = $at;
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
            $cps[] = $cp;
            $this->classes[] = PHPUnicodeTables::bidiClass($cp);
            // P1: a paragraph ends after each paragraph separator.
            if ($this->classes[count($this->classes) - 1] === 'B' && $at < $length) {
                $this->paragraphs[] = count($cps);
            }
        }
        $count = count($cps);
        $this->starts[] = $length;
        if ($count === 0) {
            $this->paragraphs = [0];
        } else {
            $this->paragraphs[] = $count;
        }
        for ($p = 0; $p + 1 < count($this->paragraphs); $p++) {
            $first = $this->paragraphs[$p];
            $size = $this->paragraphs[$p + 1] - $first;
            array_push($this->levels, ...PHPBidi::levels(
                array_slice($cps, $first, $size),
                array_slice($this->classes, $first, $size),
                $base,
            ));
        }
        $this->scripts = PHPBidi::scriptRuns($cps);
    }

    public function stretches(): array
    {
        if (! is_null($this->stretches)) {
            return $this->stretches;
        }
        $stretches = [];
        $count = count($this->levels);
        $s = 0;
        for ($i = 0; $i < $count;) {
            while ($s < count($this->scripts) && $this->scripts[$s][1] <= $i) {
                $s++;
            }
            $end = $i + 1;
            while ($end < $count && $end < $this->scripts[$s][1] && $this->levels[$end] === $this->levels[$i]) {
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
        $first = array_search($from, $this->starts, true);
        $last = array_search($to, $this->starts, true);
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

    private static function direction(int $level): TextDirection
    {
        return ($level & 1) === 1 ? TextDirection::RIGHT_TO_LEFT : TextDirection::LEFT_TO_RIGHT;
    }
}
