<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What a shader source runs for: a part of a draw, or numbers with no draw at all.
 */
enum ShaderStage: string
{
    /** runs for each corner, and says where it lands */
    case VERTEX = 'vertex';

    /** runs for each pixel, and says what colour it is */
    case FRAGMENT = 'fragment';

    /** runs over groups, reads and writes buffers, and draws nothing */
    case COMPUTE = 'compute';
}
