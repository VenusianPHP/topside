<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * The part of a draw a shader source runs for.
 */
enum ShaderStage: string
{
    /** runs for each corner, and says where it lands */
    case VERTEX = 'vertex';

    /** runs for each pixel, and says what colour it is */
    case FRAGMENT = 'fragment';
}
