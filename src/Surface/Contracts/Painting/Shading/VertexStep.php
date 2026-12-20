<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * When a layout's data moves on to its next record.
 */
enum VertexStep: string
{
    case VERTEX = 'vertex';
    case INSTANCE = 'instance';
}
