<?php

namespace Surface\Contracts\Windowing;

/**
 * How a window is shown on its display.
 */
enum WindowMode: string
{
    /** An ordinary window, with whatever border and size it was opened with. */
    case WINDOWED = 'windowed';

    /** No border, covering one display. The display keeps its own mode. */
    case BORDERLESS = 'borderless';

    /** The library's own full screen. */
    case FULL_SCREEN = 'full-screen';
}
