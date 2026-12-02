<?php

namespace Surface\Panels;

use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\NutsAndBolts\BitDepth;

/** A panel for a chip whose pixels are one bit each. */
class MonochromePanel extends PanelIC
{
    protected function kind(FormatSpec $format): bool
    {
        return $format->bit_depth === BitDepth::B1;
    }
}
