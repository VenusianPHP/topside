<?php

namespace Surface\Contracts\NutsAndBolts;

/** A 2D affine transform as it is read: x′ = a·x + c·y + e, y′ = b·x + d·y + f. */
interface Matrix
{
    /** @return array{float, float, float, float, float, float} a, b, c, d, e, f */
    public function toArray(): array;
}
