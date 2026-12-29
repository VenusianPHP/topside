<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What one colour of a target holds for each pixel.
 */
enum TextureFormat: string
{
    /** Premultiplied colour, 8 bits a channel, as the frame is. */
    case BGRA_8 = 'bgra-8';

    /** Four channels of 16-bit floats, which keep values past 1 and below 0. */
    case RGBA_16_FLOAT = 'rgba-16-float';

    /** One channel of 8 bits. */
    case R_8 = 'r-8';
}
