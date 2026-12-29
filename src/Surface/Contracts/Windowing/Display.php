<?php

namespace Surface\Contracts\Windowing;

/**
 * One display, as a windowing library reports it.
 */
final readonly class Display
{
    /**
     * @param string $id stable for as long as the display is attached
     * @param string $name the name the system gives it; empty when the library has none
     * @param int $x its upper-left corner, in points from that of the main display
     * @param int $y
     * @param int $width in points
     * @param int $height in points
     * @param float $scale pixels to a point
     * @param float $refresh frames a second, or 0 when the library does not say
     */
    public function __construct(
        public string $id,
        public string $name,
        public int $x,
        public int $y,
        public int $width,
        public int $height,
        public float $scale = 1.0,
        public float $refresh = 0.0,
    ) {}
}
