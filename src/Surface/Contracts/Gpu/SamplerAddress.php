<?php

namespace Surface\Contracts\Gpu;

/** How a texture is read past its edge. */
enum SamplerAddress
{
    case CLAMP_TO_EDGE;
    case REPEAT;
    case MIRRORED_REPEAT;
}
