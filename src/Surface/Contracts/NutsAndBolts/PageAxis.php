<?php

namespace Surface\Contracts\NutsAndBolts;

/**
 * For paged 1-bit packing, the axis one 8-pixel page byte spans: VERTICAL is 8 stacked rows to a byte, addressed by
 * column; HORIZONTAL is 8 adjacent columns.
 */
enum PageAxis: int
{
    case HORIZONTAL = 0;

    case VERTICAL = 1;
}
