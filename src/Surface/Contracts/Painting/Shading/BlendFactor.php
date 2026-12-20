<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What a draw's colour, or the colour already there, is multiplied by before the two are added. The
 * colours are premultiplied. A shader painter's package maps each to its graphics language's own.
 */
enum BlendFactor: string
{
    case ZERO = 'zero';
    case ONE = 'one';
    case SRC_ALPHA = 'src-alpha';
    case ONE_MINUS_SRC_ALPHA = 'one-minus-src-alpha';
    case ONE_MINUS_SRC_COLOR = 'one-minus-src-color';
}
