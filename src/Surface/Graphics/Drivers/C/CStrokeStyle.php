<?php

namespace Surface\Graphics\Drivers\C;

use DrawStrokeStyle;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

/**
 * The c driver's stroke style: the store's own, counted here as a StrokeStyle. The store keeps the cap and the join
 * as its own constants, so those two questions are answered here, with topside's values for them.
 */
class CStrokeStyle extends DrawStrokeStyle implements StrokeStyle
{
    public function cap(): StrokeCap
    {
        return match ($this->capCode()) {
            DRAW_CAP_BUTT => StrokeCap::BUTT,
            DRAW_CAP_ROUND => StrokeCap::ROUND,
            DRAW_CAP_SQUARE => StrokeCap::SQUARE,
        };
    }

    public function join(): StrokeJoin
    {
        return match ($this->joinCode()) {
            DRAW_JOIN_MITER => StrokeJoin::MITER,
            DRAW_JOIN_ROUND => StrokeJoin::ROUND,
            DRAW_JOIN_BEVEL => StrokeJoin::BEVEL,
        };
    }
}
