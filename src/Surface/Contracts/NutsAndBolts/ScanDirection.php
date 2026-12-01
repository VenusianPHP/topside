<?php

namespace Surface\Contracts\NutsAndBolts;

/** Which row comes first in memory. Horizontal mirroring is not part of a format. */
enum ScanDirection: int
{
    case TOP_TO_BOTTOM = 0;

    case BOTTOM_TO_TOP = 1;
}
