<?php

namespace Surface\Contracts\Toolkits\UI;

/**
 * What a pointer does on a canvas, and what the keyboard does while the canvas has its focus. A canvas
 * reports only the events it listens for; any other goes on to whatever is around it.
 */
enum CanvasEvent: string
{
    case PRESS = 'press';
    case RELEASE = 'release';
    case MOVE = 'move';
    case ENTER = 'enter';
    case LEAVE = 'leave';
    case SCROLL = 'scroll';
    case FOCUS = 'focus';
    case BLUR = 'blur';
    case KEY_PRESS = 'keyPress';
    case KEY_RELEASE = 'keyRelease';
    case TEXT = 'text';
    case COMMAND = 'command';
}
