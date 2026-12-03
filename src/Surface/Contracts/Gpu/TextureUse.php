<?php

namespace Surface\Contracts\Gpu;

/** What a texture is made for. No API adds a use later, so a texture lists every use it will have. */
enum TextureUse
{
    case TARGET;
    case SAMPLED;
}
