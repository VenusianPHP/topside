<?php

namespace Surface\Contracts\Windowing;

/**
 * What a window is opened with: only what every windowing library can set as it creates one.
 */
final readonly class WindowOptions
{
    /**
     * @param string $title the titlebar's text; empty leaves the titlebar blank
     * @param int $width in points, not pixels
     * @param int $height in points, not pixels
     * @param bool $bordered whether the window has its titlebar, buttons and frame
     * @param bool $resizable whether its edges can be dragged
     * @param WindowPlace|null $place where it opens, or null where the library puts it. A library that can place a
     *                                window moves it to lie within the display that shows most of it, and within
     *                                the main one when none does: the display it was on may be gone.
     */
    public function __construct(
        public string $title = '',
        public int $width = 640,
        public int $height = 480,
        public bool $bordered = true,
        public bool $resizable = true,
        public ?WindowPlace $place = null,
    ) {}
}
