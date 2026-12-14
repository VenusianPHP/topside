<?php

namespace Venusian\Topside\Tests\Fixtures\Fonts;

use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * The line TestTextSetter sets: its text, font and size, measured as one unit of advance per
 * character and the size split three to one above and below the baseline.
 */
final readonly class TestSetLine implements SetLine
{
    public function __construct(
        private string $text,
        private FontSource $font,
        private float $size,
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

    public function advance(): float
    {
        return (float) strlen($this->text);
    }

    public function ascent(): float
    {
        return $this->size * 0.75;
    }

    public function descent(): float
    {
        return $this->size * 0.25;
    }
}
