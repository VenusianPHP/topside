<?php

namespace Surface\Contracts\Windowing;

/**
 * Where a window is: the upper-left corner of its frame, in points from the upper-left corner of the main
 * display. It is negative on a display to the left of that one or above it.
 */
final readonly class WindowPlace
{
    public function __construct(
        public int $x,
        public int $y,
    ) {}
}
