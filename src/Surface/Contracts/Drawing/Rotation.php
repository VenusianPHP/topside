<?php

namespace Surface\Contracts\Drawing;

/**
 * How far a host is turned from the way its pixels are laid out in memory, counter-clockwise, as DRM
 * turns a plane.
 */
enum Rotation
{
    case NONE;
    case QUARTER;
    case HALF;
    case THREE_QUARTER;
}
