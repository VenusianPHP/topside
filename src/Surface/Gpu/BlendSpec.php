<?php

namespace Surface\Gpu;

use Surface\Contracts\Gpu\BlendFactor;
use Surface\Contracts\Gpu\BlendOperation;

/** How a pipeline blends: a source and a destination factor for color, the same for alpha, and one operation for both. */
readonly class BlendSpec
{
    public function __construct(
        public BlendFactor $colorSource,
        public BlendFactor $colorDestination,
        public BlendFactor $alphaSource,
        public BlendFactor $alphaDestination,
        public BlendOperation $operation = BlendOperation::ADD,
    ) {}
}
