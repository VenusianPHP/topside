<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * A linear gradient between two points in the active coordinate space.
 */
final readonly class LinearGradient implements Source
{
    /**
     * @param list<ColorStop> $stops
     */
    public function __construct(
        public float $x0,
        public float $y0,
        public float $x1,
        public float $y1,
        public array $stops,
        public Spread $spread = Spread::PAD,
    ) {}
}
