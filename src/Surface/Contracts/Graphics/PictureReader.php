<?php

namespace Surface\Contracts\Graphics;

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

interface PictureReader
{
    public function fill(Outline $outline, Paint $paint, FillRule $rule): void;

    public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void;

    public function save(): void;

    public function restore(): void;

    public function transform(Matrix $matrix): void;

    /** The clip is the inside of the path by the non-zero rule. */
    public function clip(Outline $outline): void;
}