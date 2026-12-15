<?php

namespace Surface\Contracts\Input;

/**
 * A game controller's button by where it sits: SOUTH is the bottom face button
 * whatever is printed on it (an Xbox pad's A, a PlayStation pad's cross).
 */
enum GamepadButton: string
{
    case SOUTH = 'south';
    case EAST = 'east';
    case WEST = 'west';
    case NORTH = 'north';
    case BACK = 'back';
    case GUIDE = 'guide';
    case START = 'start';
    case LEFT_STICK = 'left-stick';
    case RIGHT_STICK = 'right-stick';
    case LEFT_SHOULDER = 'left-shoulder';
    case RIGHT_SHOULDER = 'right-shoulder';
    case DPAD_UP = 'dpad-up';
    case DPAD_DOWN = 'dpad-down';
    case DPAD_LEFT = 'dpad-left';
    case DPAD_RIGHT = 'dpad-right';
}
