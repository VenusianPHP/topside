<?php

namespace Venusian\Topside\Tests\Fixtures\Fonts;

use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * The paragraph TestParagraphSetter sets: its text, font, size, width and alignment, measured as one
 * unit of advance per character, so it takes a line for each width's worth of characters, each line
 * as tall as the size.
 */
final readonly class TestSetParagraph implements SetParagraph
{
    public function __construct(
        private string $text,
        private FontSource $font,
        private float $size,
        private float $width,
        private TextAlign $align,
    ) {}

    public function count(): int
    {
        return strlen($this->text);
    }

    public function glyphs(): int
    {
        return 0;
    }

    public function glyphStride(): int
    {
        return 0;
    }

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
        return 'test';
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
        return $this->lines() * $this->size;
    }

    public function lines(): int
    {
        return (int) ceil(strlen($this->text) / $this->width);
    }

    public function ascent(): float
    {
        return $this->size * 0.75;
    }
}
