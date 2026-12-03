<?php

namespace Surface\Contracts\Gpu;

/** What a color or an alpha is multiplied by before the two are combined. */
enum BlendFactor
{
    case ZERO;
    case ONE;
    case SOURCE_COLOR;
    case ONE_MINUS_SOURCE_COLOR;
    case DESTINATION_COLOR;
    case ONE_MINUS_DESTINATION_COLOR;
    case SOURCE_ALPHA;
    case ONE_MINUS_SOURCE_ALPHA;
    case DESTINATION_ALPHA;
    case ONE_MINUS_DESTINATION_ALPHA;
}
