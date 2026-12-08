<?php

namespace Surface\Contracts\Graphics;

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Contracts\NutsAndBolts\ImageSampling;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

interface Painter
{
    /** An empty path kept the way the recorder of this picture keeps paths. */
    public function path(): PathBuilder;

    public function fill(Outline $path, Paint $paint, FillRule $rule = FillRule::NON_ZERO): static;

    public function stroke(Outline $path, Paint $paint, StrokeStyle $stroke): static;

    public function save(): static;

    public function restore(): static;

    public function transform(Matrix $matrix): static;

    /** The clip is the inside of the path by the non-zero rule. */
    public function clip(Outline $path): static;

    /** A glyph run painted with $paint, placed by the transform as a path is: its positions are from its text's top-left. */
    public function glyphs(GlyphRun $run, Paint $paint): static;

    /**
     * An image, its top-left pixel at the origin and one unit to a pixel, placed by the transform as a path is.
     *
     * @param float $opacity The whole image's, 0 to 1.
     * @param ImageSampling|null $sampling Null for the engine's library's own way.
     * @param array{int, int, int, int}|null $part x, y, width, height in the image's pixels, inside it: what is drawn,
     *                                             its top-left at the origin, with no pixel outside it read; null for
     *                                             the whole image.
     */
    public function image(Image $image, float $opacity = 1.0, ?ImageSampling $sampling = null, ?array $part = null): static;
}