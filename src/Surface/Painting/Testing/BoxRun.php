<?php

namespace Surface\Painting\Testing;

use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * The line BoxGlyphs sets: its text, an em wide for each character. It holds no glyph ids, as the
 * characters are the glyphs.
 */
final readonly class BoxRun implements SetLine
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
        return 'boxes';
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
        return strlen($this->text) * $this->size;
    }

    public function ascent(): float
    {
        return $this->size;
    }

    public function descent(): float
    {
        return 0.0;
    }
}
