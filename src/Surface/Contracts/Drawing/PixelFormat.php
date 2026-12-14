<?php

namespace Surface\Contracts\Drawing;

/**
 * The layout a host shows pixels in. The names and their byte order are DRM's fourcc names: from R8
 * up, each names one little-endian word per pixel, its highest component first.
 */
enum PixelFormat
{
    /** one bit per pixel, eight pixels a byte, the first pixel in the highest bit */
    case R1;

    /** one byte per pixel */
    case R8;

    /** 16 bits: 5 red, 6 green, 5 blue */
    case RGB565;

    /** 24 bits: 8 each of red, green and blue */
    case RGB888;

    /** 32 bits: 8 unused, then red, green and blue */
    case XRGB8888;

    /** 32 bits: alpha, then red, green and blue */
    case ARGB8888;

    /** 32 bits: 8 unused, then blue, green and red */
    case XBGR8888;

    /** 32 bits: alpha, then blue, green and red */
    case ABGR8888;
}
