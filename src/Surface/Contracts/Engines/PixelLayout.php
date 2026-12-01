<?php

namespace Surface\Contracts\Engines;

/** How one pixel of memory is laid out: its bytes in the order they are in memory, and what its color holds of its alpha. */
enum PixelLayout: string
{
    case BGRA_PREMULTIPLIED = 'bgra-premultiplied';
    case RGBA_PREMULTIPLIED = 'rgba-premultiplied';
    case BGRA_STRAIGHT = 'bgra-straight';
    case RGBA_STRAIGHT = 'rgba-straight';
}
