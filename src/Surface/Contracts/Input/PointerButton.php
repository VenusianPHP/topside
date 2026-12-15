<?php

namespace Surface\Contracts\Input;

/**
 * A mouse button. BACK and FORWARD are the two side buttons, which browsers use to go back and forward.
 */
enum PointerButton: string
{
    case LEFT = 'left';
    case MIDDLE = 'middle';
    case RIGHT = 'right';
    case BACK = 'back';
    case FORWARD = 'forward';
}
