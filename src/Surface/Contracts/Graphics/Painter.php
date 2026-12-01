<?php

namespace Surface\Contracts\Graphics;

use Surface\Contracts\NutsAndBolts\FillRule;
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
}