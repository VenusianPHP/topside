<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * A radial gradient between a focal circle and an outer circle in the active coordinate space.
 */
final readonly class RadialGradient implements Source
{
    /**
     * @param list<ColorStop> $stops
     */
    public function __construct(
        public float $cx,
        public float $cy,
        public float $radius,
        public float $fx,
        public float $fy,
        public float $focal_radius,
        public array $stops,
        public Spread $spread = Spread::PAD,
    ) {}
}
