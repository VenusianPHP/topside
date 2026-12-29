<?php

namespace Surface\Contracts\Pacing;

/**
 * Makes frame sources: one for a window, or one for the application's display when it has no window.
 */
interface FrameSourceDriver
{
    /**
     * @param string|null $window the window the frames are for, by its name; null for the application's display
     */
    public function source(?string $window = null): FrameSource;
}
