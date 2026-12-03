<?php

namespace Surface\Contracts\Gpu;

/** The formats of a texture. The two color formats are named by their byte order; DEPTH_STENCIL is the packed depth and stencil format, whichever that is on the card. */
enum TextureFormat
{
    case RGBA8;
    case BGRA8;
    case DEPTH_STENCIL;
}
