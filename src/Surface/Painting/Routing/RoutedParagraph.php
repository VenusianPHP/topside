<?php

namespace Surface\Painting\Routing;

use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A paragraph as it arrived on the painting side of a route: the run it was sent as, with the width,
 * alignment and measures its library set it to, so the painter lays it out as the sender measured it.
 */
final readonly class RoutedParagraph implements SetParagraph
{
    public function __construct(
        private RoutedGlyphRun $run,
        private float $width,
        private TextAlign $align,
        private float $height,
        private int $lines,
        private float $ascent,
    ) {}

    public function count(): int
    {
        return $this->run->count();
    }

    public function glyphs(): int
    {
        return $this->run->glyphs();
    }

    public function glyphStride(): int
    {
        return $this->run->glyphStride();
    }

    public function positions(): int
    {
        return $this->run->positions();
    }

    public function positionStride(): int
    {
        return $this->run->positionStride();
    }

    public function placement(): int
    {
        return $this->run->placement();
    }

    public function size(): float
    {
        return $this->run->size();
    }

    public function font(): FontSource
    {
        return $this->run->font();
    }

    public function library(): ?string
    {
        return $this->run->library();
    }

    public function text(): ?string
    {
        return $this->run->text();
    }

    public function outline(): ?Path
    {
        return $this->run->outline();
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

    /**
     * The run the paragraph was sent as, which keeps any shared memory mapped while it lives.
     */
    public function run(): RoutedGlyphRun
    {
        return $this->run;
    }
}
