<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * How the inside of a self-intersecting path is decided.
 */
enum FillRule: int
{
    case NON_ZERO = 0;
    case EVEN_ODD = 1;
}
