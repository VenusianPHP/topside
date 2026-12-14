<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * How a gradient or image pattern behaves beyond its bounds.
 */
enum Spread: int
{
    case PAD = 0;
    case REPEAT = 1;
    case REFLECT = 2;
}
