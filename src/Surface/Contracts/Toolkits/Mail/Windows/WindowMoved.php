<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

/**
 * The window is at another place: the upper-left corner of its frame, in points from the upper-left corner
 * of the main display.
 */
final readonly class WindowMoved
{
    public function __construct(
        public string $window,
        public int $x,
        public int $y,
    ) {}
}
