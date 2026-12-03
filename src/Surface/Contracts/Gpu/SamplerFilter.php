<?php

namespace Surface\Contracts\Gpu;

/** How a texture is read between its pixels. */
enum SamplerFilter
{
    case NEAREST;
    case LINEAR;
}
