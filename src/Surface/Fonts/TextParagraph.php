<?php

namespace Surface\Fonts;

use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A paragraph a library set and measured, kept as its text: the library breaks the text into lines
 * as it lays it out, so the run is the text, its font, its size, its width and its alignment, and
 * the painter of the same library lays it out again as it draws. It holds no glyph ids or placements
 * in memory. A package whose library wraps text answers one from its text setting driver.
 */
final readonly class TextParagraph implements SetParagraph
{
    /**
     * @param string $library the library that set the paragraph, by the name its painter draws runs of
     * @param int $count how many characters or glyphs the library set the text in
     */
    public function __construct(
        private string $library,
        private string $text,
        private int $count,
        private FontSource $font,
        private float $size,
        private float $width,
        private TextAlign $align,
        private float $height,
        private int $lines,
        private float $ascent,
    ) {}

    public function count(): int
    {
        return $this->count;
    }

    /**
     * The library keeps no glyph ids for a paragraph: it reads the text.
     */
    public function glyphs(): int
    {
        return 0;
    }

    public function glyphStride(): int
    {
        return 0;
    }

    /**
     * The library keeps no placements for a paragraph: it places each glyph as it lays the text out.
     */
    public function positions(): int
    {
        return 0;
    }

    public function positionStride(): int
    {
        return 0;
    }

    public function placement(): int
    {
        return 0;
    }

    public function size(): float
    {
        return $this->size;
    }

    public function font(): FontSource
    {
        return $this->font;
    }

    public function library(): string
    {
        return $this->library;
    }

    public function text(): string
    {
        return $this->text;
    }

    public function outline(): ?Path
    {
        return null;
    }

    public function width(): float
    {
        return $this->width;
    }

    public function align(): TextAlign
    {
        return $this->align;
    }

    public function height(): float
    {
        return $this->height;
    }

    public function lines(): int
    {
        return $this->lines;
    }

    public function ascent(): float
    {
        return $this->ascent;
    }
}
