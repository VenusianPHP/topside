<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * How pixels are sampled when an image is scaled or transformed.
 */
enum ImageFilter: int
{
    case NEAREST = 0;
    case BILINEAR = 1;
}
