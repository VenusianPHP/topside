<?php

namespace Surface\Graphics\Drivers\C;

use DrawGlyphRun;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\GlyphMemory;
use Surface\NutsAndBolts\PathMemory;

/**
 * The c driver's glyph run: the store's own, which the store keeps and hands to a reader, counted here as a GlyphRun.
 * It holds the run it was made for and answers every call from it; the ink the store keeps is that run's box.
 */
class CGlyphRun extends DrawGlyphRun implements GlyphRun
{
    public function __construct(private readonly GlyphRun $run)
    {
        parent::__construct($run->box());
    }

    public function face(): FontFace
    {
        return $this->run->face();
    }

    public function size(): float
    {
        return $this->run->size();
    }

    public function memory(): GlyphMemory
    {
        return $this->run->memory();
    }

    public function source(): FontSource
    {
        return $this->run->source();
    }

    public function count(): int
    {
        return $this->run->count();
    }

    public function box(): ?array
    {
        return $this->run->box();
    }

    public function outline(FillRule $rule): ?PathMemory
    {
        return $this->run->outline($rule);
    }

    public function mask(float $scale, MaskDepth $depth): ?GlyphMask
    {
        return $this->run->mask($scale, $depth);
    }
}
