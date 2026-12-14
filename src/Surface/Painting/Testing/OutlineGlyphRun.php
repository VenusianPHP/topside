<?php

namespace Surface\Painting\Testing;

use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * GlyphRun given as a known outline, set by no library, used by PaintingScenes so every painter can
 * be tested on the glyphs() command without requiring a font file or shaper.
 */
final readonly class OutlineGlyphRun implements GlyphRun
{
    public function __construct(
        private Path $outline,
        private float $size = 16.0,
        private int $count = 1,
        private int $glyphs_address = 0,
        private int $positions_address = 0,
        private FontSource $font = new FontSource(''),
    ) {}

    public function count(): int
    {
        return $this->count;
    }

    public function glyphs(): int
    {
        return $this->glyphs_address;
    }

    public function glyphStride(): int
    {
        return 4;
    }

    public function positions(): int
    {
        return $this->positions_address;
    }

    /**
     * Two 64-bit floats each.
     */
    public function positionStride(): int
    {
        return 16;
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

    public function library(): ?string
    {
        return null;
    }

    /**
     * A run given as an outline is drawn from its path, so it keeps no text.
     */
    public function text(): ?string
    {
        return null;
    }

    public function outline(): Path
    {
        return $this->outline;
    }
}
