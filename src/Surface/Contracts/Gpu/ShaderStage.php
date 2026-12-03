<?php

namespace Surface\Contracts\Gpu;

/** The stage a shader runs in. */
enum ShaderStage
{
    case VERTEX;
    case FRAGMENT;
}
