<?php

namespace Surface\Contracts\Gpu;

/** What is done to the stored stencil value. */
enum StencilOperation
{
    case KEEP;
    case ZERO;
    case REPLACE;
    case INCREMENT_CLAMP;
    case DECREMENT_CLAMP;
    case INVERT;
    case INCREMENT_WRAP;
    case DECREMENT_WRAP;
}
