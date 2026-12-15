<?php

namespace Surface\Muxing;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;

/**
 * A painted frame in the format its host shows.
 */
final readonly class MuxedFrame
{
    /**
     * @param list<Rect> $changed the rectangles, in pixels, that were written
     */
    public function __construct(
        public PixelMemory $memory,
        public array $changed,
    ) {}
}
