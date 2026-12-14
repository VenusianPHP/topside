<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * Line styling for stroking a path (butt cap, miter join, miter limit 10.0 by default).
 */
final readonly class Stroke
{
    /**
     * @param list<float> $dashes
     */
    public function __construct(
        public float $width,
        public StrokeCap $cap = StrokeCap::BUTT,
        public StrokeJoin $join = StrokeJoin::MITER,
        public float $miter_limit = 10.0,
        public array $dashes = [],
        public float $dash_offset = 0.0,
    ) {}
}
