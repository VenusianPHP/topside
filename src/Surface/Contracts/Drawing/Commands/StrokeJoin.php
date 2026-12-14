<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * How two segments of a stroked path meet at a corner.
 */
enum StrokeJoin: int
{
    case MITER = 0;
    case ROUND = 1;
    case BEVEL = 2;
}
