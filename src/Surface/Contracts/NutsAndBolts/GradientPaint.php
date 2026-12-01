<?php

namespace Surface\Contracts\NutsAndBolts;

/** Colours that change with the position, as they are read. */
interface GradientPaint extends Paint
{
    /** 'linear' or 'radial'. */
    public function kind(): string;

    /** @return list<float> linear: x0, y0, x1, y1; radial: cx, cy, radius */
    public function geometry(): array;

    /** @return list<array{float, float, float, float, float}> offset, red, green, blue, alpha */
    public function stops(): array;

    public function spread(): GradientSpread;
}
