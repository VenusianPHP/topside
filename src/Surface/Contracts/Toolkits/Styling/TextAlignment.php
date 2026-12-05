<?php

namespace Surface\Contracts\Toolkits\Styling;

/**
 * Horizontal text alignment: inside a view, and of a typeset text's lines in the width they are set in.
 */
enum TextAlignment: string
{
    case LEFT = 'left';
    case CENTER = 'center';
    case RIGHT = 'right';
}
