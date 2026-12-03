<?php

namespace Surface\Gpu;

use Surface\Contracts\Gpu\StencilOperation;

/** What one face does to the stencil when the test fails, when the depth test fails, and when both pass. */
readonly class StencilFace
{
    public function __construct(
        public StencilOperation $fail = StencilOperation::KEEP,
        public StencilOperation $depthFail = StencilOperation::KEEP,
        public StencilOperation $pass = StencilOperation::KEEP,
    ) {}
}
