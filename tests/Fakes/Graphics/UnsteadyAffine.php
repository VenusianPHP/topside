<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\NutsAndBolts\Affine;

/** A transform whose components are not finite, which Affine's own constructor never lets exist. */
readonly class UnsteadyAffine extends Affine
{
    public function __construct()
    {
    }

    public function toArray(): array
    {
        return [1.0, 0.0, 0.0, 1.0, INF, 0.0];
    }
}
