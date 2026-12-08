<?php

namespace Surface\Typography;

use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\Typography\CaretAffinity;
use Surface\Contracts\Typography\TypographyException;

/**
 * Text laid out: its lines, and how wide and tall it is, in drawing units. It is measured before it is drawn.
 *
 * It answers where its characters are, for a caret and a selection. A place in it is a byte of the text given, from 0 to
 * its length, and is before that byte; a caret stands only between characters as a reader sees them, and a place that is
 * inside one, or inside a paragraph's separator, is taken as the one before it. Every coordinate is in drawing units from
 * the text's top-left, y down.
 */
readonly class TypesetText
{
    /**
     * @param list<TypesetLine> $lines
     * @param TextQueries|null $queries what answers where its characters are; null for a text that no setter made
     */
    public function __construct(
        public array $lines,
        public float $width,
        public float $height,
        private ?TextQueries $queries = null,
    ) {}

    /** @return list<GlyphRun> Every line's runs, line by line. */
    public function runs(): array
    {
        return array_merge(...array_map(static fn (TypesetLine $line): array => $line->runs, $this->lines));
    }

    /** Records every run, line by line, in its span's paint, or in $paint where its span has none. */
    public function draw(Painter $painter, Paint $paint): void
    {
        foreach ($this->lines as $line) {
            foreach ($line->placed as $placed) {
                $painter->glyphs($placed->run, $placed->paint ?? $paint);
            }
        }
    }

    /**
     * The place nearest a point: before or after the character it is in, whichever edge is nearer.
     *
     * @throws TypographyException When the point is not two finite numbers, the line breaker finds no caret stops, or no
     *                             setter made the text.
     */
    public function position(float $x, float $y): TextPosition
    {
        return $this->queries()->position($x, $y);
    }

    /**
     * Where a caret at a place is drawn. The affinity matters where a line wraps and where two directions meet.
     *
     * @throws TypographyException When the offset is not within 0 and the text's length, the line breaker finds no caret
     *                             stops, or no setter made the text.
     */
    public function caret(int $offset, CaretAffinity $affinity = CaretAffinity::DOWNSTREAM): Caret
    {
        return $this->queries()->caret($offset, $affinity);
    }

    /**
     * The boxes that cover bytes $from up to $to, line by line, left to right, each as tall as its line.
     *
     * @return list<array{float, float, float, float}> each one's left, top, right and bottom
     *
     * @throws TypographyException When the bytes are not a range of the text's, the line breaker finds no caret stops, or
     *                             no setter made the text.
     */
    public function boxes(int $from, int $to): array
    {
        return $this->queries()->boxes($from, $to);
    }

    /**
     * The place before one in the order of the text; 0 before 0.
     *
     * @throws TypographyException As caret().
     */
    public function stopBefore(int $offset): int
    {
        return $this->queries()->stopBefore($offset);
    }

    /**
     * The place after one in the order of the text; the text's length after its length.
     *
     * @throws TypographyException As caret().
     */
    public function stopAfter(int $offset): int
    {
        return $this->queries()->stopAfter($offset);
    }

    /**
     * The place one character to the left on the screen, whatever the direction of the text there; the place given where
     * there is none.
     *
     * @throws TypographyException As caret().
     */
    public function stopLeft(int $offset, CaretAffinity $affinity = CaretAffinity::DOWNSTREAM): TextPosition
    {
        return $this->queries()->beside($offset, $affinity, false);
    }

    /**
     * The place one character to the right on the screen, as stopLeft() is to the left.
     *
     * @throws TypographyException As caret().
     */
    public function stopRight(int $offset, CaretAffinity $affinity = CaretAffinity::DOWNSTREAM): TextPosition
    {
        return $this->queries()->beside($offset, $affinity, true);
    }

    /**
     * The first byte of the word a place is in, and the byte after its last. Spaces between two words are a word of
     * their own.
     *
     * @return array{int, int}
     *
     * @throws TypographyException As caret().
     */
    public function word(int $offset): array
    {
        return $this->queries()->word($offset);
    }

    /**
     * The word boundary before a place; 0 before 0.
     *
     * @throws TypographyException As caret().
     */
    public function wordBefore(int $offset): int
    {
        return $this->queries()->wordBefore($offset);
    }

    /**
     * The word boundary after a place; the text's length after its length.
     *
     * @throws TypographyException As caret().
     */
    public function wordAfter(int $offset): int
    {
        return $this->queries()->wordAfter($offset);
    }

    /** @throws TypographyException When no setter made the text. */
    private function queries(): TextQueries
    {
        return $this->queries ?? throw new TypographyException('A typeset text answers where its characters are when a text setter made it.');
    }
}
