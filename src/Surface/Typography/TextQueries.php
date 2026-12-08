<?php

namespace Surface\Typography;

use Closure;
use Surface\Contracts\Typography\CaretAffinity;
use Surface\Contracts\Typography\CaretBreaker;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\Typesetter;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;

/**
 * The questions a typeset text answers of its characters: the place at a point, where a place is drawn, the boxes of a
 * range, and the places and words around one. It counts in paragraphs, lines and runs; what lies within a run is asked
 * of the typesetter, over the caret stops and word boundaries its breaker found.
 */
readonly class TextQueries
{
    /** The characters that end a line and no paragraph. */
    private const array LINE_ENDING = [0x0B, 0x0C, 0x85, 0x2028, 0x2029];

    /**
     * @param list<array{int, int, ShapedParagraph}> $paragraphs each one's first byte of the text, its first line, and
     *                                                           what it is set from
     * @param list<TypesetLine> $lines
     * @param int $length the text's bytes
     */
    public function __construct(
        private array $paragraphs,
        private array $lines,
        private int $length,
        private float $height,
        private TextDirection $direction,
        private Typesetter $typesetter,
        private LineBreaker $breaker,
    ) {}

    /** @throws TypographyException When the point is not two finite numbers, or the breaker finds no caret stops. */
    public function position(float $x, float $y): TextPosition
    {
        foreach (['x' => $x, 'y' => $y] as $name => $value) {
            if (! is_finite($value)) {
                throw new TypographyException("A point's {$name} is a finite number, got {$value}.");
            }
        }
        $breaker = $this->caretBreaker();
        $line = $this->lines[self::last(count($this->lines), fn (int $i): bool => $this->lines[$i]->top <= $y)];
        if ($line->placed === []) {
            return new TextPosition($line->from, CaretAffinity::DOWNSTREAM, false);
        }
        $end = $line->placed[array_key_last($line->placed)];
        $inside = $y >= 0.0 && $y < $this->height && $x >= $line->placed[0]->left && $x < $end->left + $end->advance;
        $x = max($line->placed[0]->left, min($x, $end->left + $end->advance));
        $run = $end;
        foreach ($line->placed as $placed) {
            if ($placed->advance > 0.0) {
                $run = $placed;
                if ($x < $placed->left + $placed->advance) {
                    break;
                }
            }
        }
        $paragraph = $this->paragraphs[$this->paragraphAt($run->base)][2];
        [$stops, $stop] = $paragraph->stops($breaker, $this->typesetter);
        $distance = $run->direction === TextDirection::RIGHT_TO_LEFT ? $run->left + $run->advance - $x : $x - $run->left;
        [$at, $after] = $this->typesetter->stop($run->shaped, $run->from - $run->base, $run->to - $run->base, $distance, $stops, $stop);
        if (! $after && self::lineEndingBefore($paragraph->text, $at) > 0) {
            return new TextPosition($run->base + $this->typesetter->around($stops, $stop, $at)[1], CaretAffinity::DOWNSTREAM, $inside);
        }

        return new TextPosition($run->base + $at, $after ? CaretAffinity::DOWNSTREAM : CaretAffinity::UPSTREAM, $inside);
    }

    /** @throws TypographyException When the offset is not the text's, or the breaker finds no caret stops. */
    public function caret(int $offset, CaretAffinity $affinity): Caret
    {
        $this->within($offset);
        [$stop, $at] = $this->place($offset, $affinity);
        $line = $this->lines[$at];
        $run = self::runAt(array_map(static fn (PlacedRun $placed): array => [$placed, $placed->from, $placed->to], $line->placed), $stop, $affinity);
        if (is_null($run)) {
            return new Caret($line->left, $line->top, $line->height, $this->direction);
        }
        $placed = $line->placed[$run];

        return new Caret($this->edge($placed, $stop), $line->top, $line->height, $placed->direction);
    }

    /**
     * @return list<array{float, float, float, float}>
     *
     * @throws TypographyException When the bytes are not a range of the text's, or the breaker finds no caret stops.
     */
    public function boxes(int $from, int $to): array
    {
        if ($from < 0 || $to > $this->length || $from > $to) {
            throw new TypographyException("Bytes {$from} up to {$to} are not a range of the text's {$this->length} bytes.");
        }
        [$from, $first] = $this->place($from, CaretAffinity::DOWNSTREAM);
        [$to] = $this->place($to, CaretAffinity::DOWNSTREAM);
        $boxes = [];
        for ($i = $first; isset($this->lines[$i]) && $this->lines[$i]->from < $to; $i++) {
            $line = $this->lines[$i];
            $touching = null;
            foreach ($line->placed as $placed) {
                $a = max($from, $placed->from);
                $b = min($to, $placed->to);
                if ($a >= $b) {
                    continue;
                }
                $edges = [$this->edge($placed, $a), $this->edge($placed, $b)];
                [$left, $right] = [min($edges), max($edges)];
                if ($left === $right) {
                    continue;
                }
                if (! is_null($touching) && $boxes[$touching][2] === $left) {
                    $boxes[$touching][2] = $right;
                    continue;
                }
                $touching = count($boxes);
                $boxes[] = [$left, $line->top, $right, $line->top + $line->height];
            }
        }

        return $boxes;
    }

    /** @throws TypographyException When the offset is not the text's, or the breaker finds no caret stops. */
    public function stopBefore(int $offset): int
    {
        $this->within($offset);
        [$number, $at] = $this->inParagraph($offset);
        [$here, $before] = $this->around($number, $at);

        return $here === 0 ? $this->endBefore($number) : $this->paragraphs[$number][0] + $before;
    }

    /** @throws TypographyException When the offset is not the text's, or the breaker finds no caret stops. */
    public function stopAfter(int $offset): int
    {
        $this->within($offset);
        [$number, $at] = $this->inParagraph($offset);
        [, , $after] = $this->around($number, $at);

        return $at === strlen($this->paragraphs[$number][2]->text) ? $this->startAfter($number) : $this->paragraphs[$number][0] + $after;
    }

    /**
     * The place one character to the right on the screen, or to the left.
     *
     * @throws TypographyException When the offset is not the text's, or the breaker finds no caret stops.
     */
    public function beside(int $offset, CaretAffinity $affinity, bool $right): TextPosition
    {
        $this->within($offset);
        [$stop, $line] = $this->place($offset, $affinity);
        $runs = $this->withoutLineEnding($this->lines[$line]);
        $at = self::runAt($runs, $stop, $affinity);
        if (! is_null($at)) {
            [$placed, $from, $to] = $runs[$at];
            $onward = $right === ($placed->direction === TextDirection::LEFT_TO_RIGHT);
            $next = $onward ? $this->stopPast($placed, $stop) : $this->stopShortOf($placed, $stop);
            if ($next !== $stop && $next >= $from && $next <= $to) {
                return new TextPosition($next, $onward ? CaretAffinity::UPSTREAM : CaretAffinity::DOWNSTREAM, true);
            }
            $neighbor = $runs[$right ? $at + 1 : $at - 1] ?? null;
            if (! is_null($neighbor)) {
                [$placed, $from, $to] = $neighbor;

                return $right === ($placed->direction === TextDirection::LEFT_TO_RIGHT)
                    ? new TextPosition(min($to, $this->stopPast($placed, $from)), CaretAffinity::UPSTREAM, true)
                    : new TextPosition(max($from, $this->stopShortOf($placed, $to)), CaretAffinity::DOWNSTREAM, true);
            }
        }
        $next = $this->lines[$right === ($this->direction === TextDirection::LEFT_TO_RIGHT) ? $line + 1 : $line - 1] ?? null;
        if (is_null($next)) {
            return new TextPosition($stop, $affinity, true);
        }
        $runs = $this->withoutLineEnding($next);
        if ($runs === []) {
            return new TextPosition($next->from, CaretAffinity::DOWNSTREAM, true);
        }
        [$placed, $from, $to] = $runs[$right ? 0 : array_key_last($runs)];

        return $right === ($placed->direction === TextDirection::LEFT_TO_RIGHT)
            ? new TextPosition($from, CaretAffinity::DOWNSTREAM, true)
            : new TextPosition($to, CaretAffinity::UPSTREAM, true);
    }

    /**
     * @return array{int, int}
     *
     * @throws TypographyException When the offset is not the text's, or the breaker finds no word boundaries.
     */
    public function word(int $offset): array
    {
        $this->within($offset);
        [$number, $at] = $this->inParagraph($offset);
        [$base, , $paragraph] = $this->paragraphs[$number];
        [$here, $before, $after] = $this->aroundWord($number, $at);

        return $at === strlen($paragraph->text) ? [$base + $before, $base + $here] : [$base + $here, $base + $after];
    }

    /** @throws TypographyException When the offset is not the text's, or the breaker finds no word boundaries. */
    public function wordBefore(int $offset): int
    {
        $this->within($offset);
        [$number, $at] = $this->inParagraph($offset);
        [$here, $before] = $this->aroundWord($number, $at);

        return $at === 0 ? $this->endBefore($number) : $this->paragraphs[$number][0] + ($here === $at ? $before : $here);
    }

    /** @throws TypographyException When the offset is not the text's, or the breaker finds no word boundaries. */
    public function wordAfter(int $offset): int
    {
        $this->within($offset);
        [$number, $at] = $this->inParagraph($offset);
        [, , $after] = $this->aroundWord($number, $at);

        return $at === strlen($this->paragraphs[$number][2]->text) ? $this->startAfter($number) : $this->paragraphs[$number][0] + $after;
    }

    /**
     * The stop an offset is taken as, and the number of the line it is drawn on.
     *
     * @return array{int, int}
     */
    private function place(int $offset, CaretAffinity $affinity): array
    {
        [$number, $at] = $this->inParagraph($offset);
        [$base, $first, $paragraph] = $this->paragraphs[$number];
        [$here] = $this->around($number, $at);
        $stop = $base + $here;
        $count = ($this->paragraphs[$number + 1][1] ?? count($this->lines)) - $first;
        $line = $first + self::last($count, fn (int $i): bool => $this->lines[$first + $i]->from <= $stop);
        if ($affinity === CaretAffinity::UPSTREAM && $line > $first && $this->lines[$line]->from === $stop && self::lineEndingBefore($paragraph->text, $here) === 0) {
            $line--;
        }

        return [$stop, $line];
    }

    /**
     * The number of the run a stop belongs to: the one after it or the one before it, by the affinity, or the other where
     * the line has no such run; past the bytes of every run, the last in the text's order. Null for no runs.
     *
     * @param list<array{PlacedRun, int, int}> $runs each run, its first byte, and the byte after its last
     */
    private static function runAt(array $runs, int $stop, CaretAffinity $affinity): ?int
    {
        $before = $after = $last = null;
        foreach ($runs as $i => [, $from, $to]) {
            if ($from <= $stop && $stop < $to) {
                $after = $i;
            }
            if ($from < $stop && $stop <= $to) {
                $before = $i;
            }
            if (is_null($last) || $to > $runs[$last][2]) {
                $last = $i;
            }
        }

        return ($affinity === CaretAffinity::UPSTREAM ? $before ?? $after : $after ?? $before) ?? $last;
    }

    /**
     * The line's runs that hold bytes before the line-ending character it ends with, each with its first byte and the byte
     * after its last of those.
     *
     * @return list<array{PlacedRun, int, int}>
     */
    private function withoutLineEnding(TypesetLine $line): array
    {
        $runs = [];
        foreach ($line->placed as $placed) {
            $to = $placed->to;
            if ($to === $line->to) {
                $to -= self::lineEndingBefore($this->paragraphs[$this->paragraphAt($placed->base)][2]->text, $to - $placed->base);
            }
            if ($placed->from < $to) {
                $runs[] = [$placed, $placed->from, $to];
            }
        }

        return $runs;
    }

    /** Where byte $at of the text lies on the run's line, from the text's left. */
    private function edge(PlacedRun $placed, int $at): float
    {
        $onward = $placed->direction === TextDirection::LEFT_TO_RIGHT;
        if ($at === $placed->from || $at === $placed->to) {
            return ($at === $placed->from) === $onward ? $placed->left : $placed->left + $placed->advance;
        }
        [$stops, $stop] = $this->stopsOf($this->paragraphAt($placed->base));
        $reach = $this->typesetter->reach($placed->shaped, $placed->from - $placed->base, $at - $placed->base, $stops, $stop);

        return $onward ? $placed->left + $reach : $placed->left + $placed->advance - $reach;
    }

    /** The stop of the run's paragraph after byte $at of the text. */
    private function stopPast(PlacedRun $placed, int $at): int
    {
        return $placed->base + $this->around($this->paragraphAt($placed->base), $at - $placed->base)[2];
    }

    /** The stop of the run's paragraph before byte $at of the text. */
    private function stopShortOf(PlacedRun $placed, int $at): int
    {
        [$here, $before] = $this->around($this->paragraphAt($placed->base), $at - $placed->base);

        return $placed->base + ($placed->base + $here === $at ? $before : $here);
    }

    /**
     * The number of the paragraph an offset lies in, and the byte of it; its end for an offset inside a separator.
     *
     * @return array{int, int}
     */
    private function inParagraph(int $offset): array
    {
        $number = $this->paragraphAt($offset);
        [$base, , $paragraph] = $this->paragraphs[$number];

        return [$number, min($offset - $base, strlen($paragraph->text))];
    }

    /** The number of the last paragraph that starts at or before the offset. */
    private function paragraphAt(int $offset): int
    {
        return self::last(count($this->paragraphs), fn (int $i): bool => $this->paragraphs[$i][0] <= $offset);
    }

    /** The end of the paragraph before the numbered one; 0 for the first. */
    private function endBefore(int $number): int
    {
        return $number === 0 ? 0 : $this->paragraphs[$number - 1][0] + strlen($this->paragraphs[$number - 1][2]->text);
    }

    /** The first byte of the paragraph after the numbered one; the text's length for the last. */
    private function startAfter(int $number): int
    {
        return $this->paragraphs[$number + 1][0] ?? $this->length;
    }

    /** @return array{int, int, int} The caret stops around a byte of the numbered paragraph. */
    private function around(int $number, int $at): array
    {
        [$stops, $stop] = $this->stopsOf($number);

        return $this->typesetter->around($stops, $stop, $at);
    }

    /** @return array{int, int, int} The word boundaries around a byte of the numbered paragraph. */
    private function aroundWord(int $number, int $at): array
    {
        [$words, $word] = $this->paragraphs[$number][2]->words($this->caretBreaker(), $this->typesetter);

        return $this->typesetter->around($words, $word, $at);
    }

    /** @return array{BreakMemory, int} */
    private function stopsOf(int $number): array
    {
        return $this->paragraphs[$number][2]->stops($this->caretBreaker(), $this->typesetter);
    }

    /** @throws TypographyException When the line breaker finds no caret stops. */
    private function caretBreaker(): CaretBreaker
    {
        return $this->breaker instanceof CaretBreaker ? $this->breaker : throw new TypographyException('The line breaker '.$this->breaker::class.' finds no caret stops or words.');
    }

    /** @throws TypographyException When the offset is not within 0 and the text's length. */
    private function within(int $offset): void
    {
        if ($offset < 0 || $offset > $this->length) {
            throw new TypographyException("Byte {$offset} is not within 0 and the text's length, {$this->length}.");
        }
    }

    /** How many bytes the line-ending character just before byte $at of a paragraph is; 0 for no such character. */
    private static function lineEndingBefore(string $text, int $at): int
    {
        $first = $at - 1;
        while ($first > 0 && (ord($text[$first]) & 0xC0) === 0x80) {
            $first--;
        }

        return $first >= 0 && in_array(mb_ord(substr($text, $first, $at - $first), 'UTF-8'), self::LINE_ENDING, true) ? $at - $first : 0;
    }

    /**
     * The last of $count numbers from 0 that $holds is true for, by halves; 0 when it is true for none. It is true for
     * every number before one it is true for.
     *
     * @param Closure(int): bool $holds
     */
    private static function last(int $count, Closure $holds): int
    {
        $low = 0;
        $high = $count - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            if ($holds($middle)) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }

        return $low;
    }
}
