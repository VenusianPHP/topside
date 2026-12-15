<?php

namespace Surface\Contracts\Muxing;

use Surface\Contracts\Drawing\PixelFormat;

/**
 * One conversion a library does in one go. A conversion in place turns the pixels it is handed into
 * the other format where they lie, in rows of the same length.
 */
final readonly class PixelConversion
{
    public function __construct(
        public PixelFormat $from,
        public PixelFormat $to,
        public bool $in_place = false,
    ) {}
}
