<?php

namespace Surface\Contracts\Drawing;

/**
 * What a host gives a surface to draw through: a native handle, pixel memory, both or neither. A host
 * that gives neither still gives geometry, which says how large a frame must be and in what format.
 */
final readonly class SurfaceBacking
{
    public function __construct(
        public ?NativeHandle $handle = null,
        public ?PixelMemory $memory = null,
    ) {}
}
