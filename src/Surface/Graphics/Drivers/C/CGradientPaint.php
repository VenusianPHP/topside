<?php

namespace Surface\Graphics\Drivers\C;

use DrawGradientPaint;
use Surface\Contracts\NutsAndBolts\GradientPaint;
use Surface\Contracts\NutsAndBolts\GradientSpread;

/**
 * The c driver's gradient: the store's own, counted here as a GradientPaint. The store keeps the spread as its own
 * constant, so that one question is answered here, with topside's value for it.
 */
class CGradientPaint extends DrawGradientPaint implements GradientPaint
{
    public function spread(): GradientSpread
    {
        return match ($this->spreadCode()) {
            DRAW_SPREAD_PAD => GradientSpread::PAD,
            DRAW_SPREAD_REPEAT => GradientSpread::REPEAT,
            DRAW_SPREAD_REFLECT => GradientSpread::REFLECT,
        };
    }
}
