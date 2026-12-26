<?php

namespace Surface\Contracts\Windowing;

/**
 * Whether a window and the widgets in it are drawn light or dark.
 */
enum Appearance: string
{
    /** As the person has set the system, and changing when they change it. */
    case SYSTEM = 'system';
    case LIGHT = 'light';
    case DARK = 'dark';
}
