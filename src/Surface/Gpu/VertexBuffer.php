<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\Contracts\Gpu\VertexRate;

/** One vertex buffer of a layout: its stride in bytes, and whether it is read for each vertex or each instance. */
readonly class VertexBuffer
{
    /** @throws InvalidArgumentException When the stride is below 1. */
    public function __construct(
        public int $stride,
        public VertexRate $rate = VertexRate::VERTEX,
    ) {
        if ($stride < 1) {
            throw new InvalidArgumentException("A vertex buffer's stride is 1 byte or more, got {$stride}.");
        }
    }
}
