<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * One stop along a gradient, from 0.0 to 1.0, with an unpremultiplied 0xAARRGGBB color.
 */
final readonly class ColorStop
{
    public function __construct(
        public float $offset,
        public int $color,
    ) {}
}
