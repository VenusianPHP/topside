<?php

namespace Surface\Painting\Routing;

use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A glyph run as it arrived on the painting side of a route. On a thread its ids and positions are
 * the sender's addresses; on a worker process they sit in one shared memory copy, ids first, which
 * this object keeps mapped while it lives.
 */
final readonly class RoutedGlyphRun implements GlyphRun
{
    public function __construct(
        private ?Path $outline,
        private float $size,
        private int $count,
        private int $glyphs,
        private int $positions,
        private FontSource $font,
        private ?string $library,
        private int $placement,
        private int $glyph_stride,
        private int $position_stride,
        private ?string $text = null,
        private ?SharedPixelBuffer $shared = null,
    ) {}

    public function count(): int
    {
        return $this->count;
    }

    public function glyphs(): int
    {
        return $this->glyphs;
    }

    public function glyphStride(): int
    {
        return $this->glyph_stride;
    }

    public function positions(): int
    {
        return $this->positions;
    }

    public function positionStride(): int
    {
        return $this->position_stride;
    }

    public function placement(): int
    {
        return $this->placement;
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
        return $this->library;
    }

    public function text(): ?string
    {
        return $this->text;
    }

    public function outline(): ?Path
    {
        return $this->outline;
    }

    public function shared(): ?SharedPixelBuffer
    {
        return $this->shared;
    }
}
