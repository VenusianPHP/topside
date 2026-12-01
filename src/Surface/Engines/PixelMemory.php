<?php

namespace Surface\Engines;

use Surface\Contracts\Engines\PixelLayout;

readonly class PixelMemory
{
    public function __construct(
        public int $address,
        public int $width,
        public int $height,
        public int $stride,
        public PixelLayout $layout,
        public object $owner,            // kept so the memory outlives its reader
    ) {}
}