<?php

namespace Surface\Contracts\NutsAndBolts;

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\GlyphMemory;
use Surface\NutsAndBolts\PathMemory;

/**
 * Glyphs of one face at one size, placed: the operand Painter::glyphs() takes, as an Outline is the operand fill()
 * takes. The run holds its face, so a recorded run can always be drawn. Its memory does not change.
 */
interface GlyphRun
{
    public function face(): FontFace;

    public function size(): float;

    /** Where the run's glyphs and their positions are, laid out as GlyphMemory says. */
    public function memory(): GlyphMemory;

    public function source(): FontSource;

    /** How many glyphs. */
    public function count(): int;

    /**
     * The smallest box around every glyph's ink, from the text's top-left, y down; null when no glyph has ink. It is
     * not the line box: an accent above the ascent or an italic's overhang lies outside that.
     *
     * @return array{float, float, float, float}|null min x, min y, max x, max y
     */
    public function box(): ?array;

    /** Every glyph filled by $rule, as one path in drawing units, y down; null when none is, and for a face with no outlines. */
    public function outline(FillRule $rule): ?PathMemory;

    /**
     * The run's coverage at a pixel scale, laid from a whole device pixel, in the depth an engine's library takes; null
     * when no glyph has ink.
     *
     * @throws TypographyException When the scale is not a finite number above 0.
     */
    public function mask(float $scale, MaskDepth $depth): ?GlyphMask;
}
