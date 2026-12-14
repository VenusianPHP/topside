<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * An axis-aligned rectangle in points or image pixels.
 */
final readonly class Rect
{
    public function __construct(
        public float $x,
        public float $y,
        public float $width,
        public float $height,
    ) {}
}
