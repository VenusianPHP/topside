<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

use Surface\Contracts\Windowing\WindowMode;

/**
 * The window is in another mode: windowed, borderless over a display, or full screen. Posted once the
 * library reports it has happened, whoever asked.
 */
final readonly class WindowModeChanged
{
    public function __construct(
        public string $window,
        public WindowMode $mode,
    ) {}
}
