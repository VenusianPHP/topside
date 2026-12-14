<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * How the open ends of a stroked path are drawn.
 */
enum StrokeCap: int
{
    case BUTT = 0;
    case ROUND = 1;
    case SQUARE = 2;
}
