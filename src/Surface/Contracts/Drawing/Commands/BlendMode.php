<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * The blend modes shared across target engines.
 */
enum BlendMode: int
{
    case NORMAL = 0;
    case MULTIPLY = 1;
    case SCREEN = 2;
    case OVERLAY = 3;
    case DARKEN = 4;
    case LIGHTEN = 5;
    case COLOR_DODGE = 6;
    case COLOR_BURN = 7;
    case HARD_LIGHT = 8;
    case SOFT_LIGHT = 9;
    case DIFFERENCE = 10;
    case EXCLUSION = 11;
    case ADD = 12;
}
