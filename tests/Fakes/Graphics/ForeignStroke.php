<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

/** A stroke style no recorder made: 6 wide, round caps, bevel joins, dashes of 3 and 1 starting 2 in. */
class ForeignStroke implements StrokeStyle
{
    use Asked;

    public float $width = 6.0;

    public function width(): float
    {
        $this->counted('width');

        return $this->width;
    }

    public function cap(): StrokeCap
    {
        $this->counted('cap');

        return StrokeCap::ROUND;
    }

    public function join(): StrokeJoin
    {
        $this->counted('join');

        return StrokeJoin::BEVEL;
    }

    public function miterLimit(): float
    {
        $this->counted('miterLimit');

        return 4.0;
    }

    public function dashes(): array
    {
        $this->counted('dashes');

        return [3.0, 1.0];
    }

    public function dashOffset(): float
    {
        $this->counted('dashOffset');

        return 2.0;
    }

    public function reach(): float
    {
        $this->counted('reach');

        return $this->width / 2;
    }
}
