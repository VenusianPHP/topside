<?php

namespace Surface\Contracts\Input;

/**
 * A game controller's axis. A stick reads -1 to 1, with +x to the right and +y down; a trigger reads
 * 0 at rest to 1 pulled all the way.
 */
enum GamepadAxis: string
{
    case LEFT_X = 'left-x';
    case LEFT_Y = 'left-y';
    case RIGHT_X = 'right-x';
    case RIGHT_Y = 'right-y';
    case LEFT_TRIGGER = 'left-trigger';
    case RIGHT_TRIGGER = 'right-trigger';
}
