<?php

namespace Surface\Panels;

use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\PixelFormat;

/** A panel for a chip whose pixels are colors in rows: 12, 16, 18 or 24 bits each. */
class ColorTFTPanel extends PanelIC
{
    protected function kind(FormatSpec $format): bool
    {
        return $format->pixel_format === PixelFormat::ROW_MAJOR
            && in_array($format->bit_depth, [BitDepth::B12, BitDepth::B16, BitDepth::B18, BitDepth::B24], true);
    }
}
