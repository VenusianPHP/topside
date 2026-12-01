<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

/** A picture reader that keeps the outline objects it is handed, in order. */
class LogOutlineReader implements PictureReader
{
    /** @var list<Outline> */
    public array $outlines = [];

    public function fill(Outline $outline, Paint $paint, FillRule $rule): void
    {
        $this->outlines[] = $outline;
    }

    public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void
    {
        $this->outlines[] = $outline;
    }

    public function save(): void {}

    public function restore(): void {}

    public function transform(Matrix $matrix): void {}

    public function clip(Outline $outline): void
    {
        $this->outlines[] = $outline;
    }
}
