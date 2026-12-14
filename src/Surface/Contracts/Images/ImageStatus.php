<?php

namespace Surface\Contracts\Images;

/**
 * The lifecycle state of a decoded image's pixels.
 */
enum ImageStatus: string
{
    case UNLOADED = 'unloaded';
    case LOADED = 'loaded';
}
