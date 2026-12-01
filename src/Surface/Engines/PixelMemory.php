<?php

namespace Surface\Engines;

use Surface\NutsAndBolts\FormatSpec;

readonly class PixelMemory
{
    public function __construct(
        public int $address,
        public int $width,
        public int $height,
        public int $stride,
        public FormatSpec $format,
        public object $owner,            // kept so the memory outlives its reader
    ) {}
}