<?php

namespace Surface\Contracts\Gpu;

/** How vertices make triangles. A 2D engine draws a line as triangles. */
enum PrimitiveKind
{
    case TRIANGLE_LIST;
    case TRIANGLE_STRIP;
}
