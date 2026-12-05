<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Typesetter;
use Surface\Contracts\Typography\TypographyException;

/**
 * The GlyphRun a typesetter's place() makes: its face, its size, its memory and its typesetter. Its ink box, its
 * outline and its masks come from that typesetter, out of the glyphs it keeps.
 */
class TypesetRun implements GlyphRun
{
    private bool $measured = false;

    /** @var array{float, float, float, float}|null */
    private ?array $ink = null;

    /** @var array<string, PathMemory|null> The outline asked for each fill rule, by the rule's value. */
    private array $outlines = [];

    /** @throws TypographyException When the size is not a finite number above 0. */
    public function __construct(
        private readonly FontFace $face,
        private readonly float $size,
        private readonly GlyphMemory $memory,
        private readonly Typesetter $typesetter,
    ) {
        if (! is_finite($size) || $size <= 0.0) {
            throw new TypographyException("A glyph run's size is a finite number above 0, got {$size}.");
        }
    }

    public function face(): FontFace
    {
        return $this->face;
    }

    public function size(): float
    {
        return $this->size;
    }

    public function memory(): GlyphMemory
    {
        return $this->memory;
    }

    public function source(): FontSource
    {
        return $this->face->source();
    }

    public function count(): int
    {
        return $this->memory->count;
    }

    /** Asked of the typesetter once. */
    public function box(): ?array
    {
        if (! $this->measured) {
            $this->ink = $this->typesetter->ink($this);
            $this->measured = true;
        }

        return $this->ink;
    }

    /** The run holds it once asked. */
    public function outline(FillRule $rule): ?PathMemory
    {
        if (! array_key_exists($rule->value, $this->outlines)) {
            $this->outlines[$rule->value] = $this->face->outlines() ? $this->typesetter->outline($this, $rule) : null;
        }

        return $this->outlines[$rule->value];
    }

    /** The typesetter keeps it under its bound for masks. */
    public function mask(float $scale, MaskDepth $depth): ?GlyphMask
    {
        if (! is_finite($scale) || $scale <= 0.0) {
            throw new TypographyException("A mask's scale is a finite number above 0, got {$scale}.");
        }

        return is_null($this->box()) ? null : $this->typesetter->mask($this, $scale, $depth);
    }
}
