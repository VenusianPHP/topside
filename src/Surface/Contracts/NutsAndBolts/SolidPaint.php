<?php

namespace Surface\Contracts\NutsAndBolts;

/** One colour, as it is read. */
interface SolidPaint extends Paint
{
    /** @return array{float, float, float, float} red, green, blue, alpha, each 0 to 1 */
    public function components(): array;
}
