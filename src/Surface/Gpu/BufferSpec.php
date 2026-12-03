<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\Contracts\Gpu\BufferUse;

/** A buffer wanted: its length in bytes and what it holds. */
readonly class BufferSpec
{
    /** @throws InvalidArgumentException When the length is below 1. */
    public function __construct(
        public int $length,
        public BufferUse $use,
    ) {
        if ($length < 1) {
            throw new InvalidArgumentException("A buffer is 1 byte or more, got {$length}.");
        }
    }
}
