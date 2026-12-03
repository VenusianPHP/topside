<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\Contracts\Gpu\VertexFormat;

/** One vertex attribute: its location, the index of the buffer it reads, its format and its byte offset. */
readonly class VertexAttribute
{
    /** @throws InvalidArgumentException When the location, the buffer or the offset is below 0. */
    public function __construct(
        public int $location,
        public int $buffer,
        public VertexFormat $format,
        public int $offset = 0,
    ) {
        if ($location < 0 || $buffer < 0 || $offset < 0) {
            throw new InvalidArgumentException("A vertex attribute's location, buffer and offset are 0 or more, got {$location}, {$buffer} and {$offset}.");
        }
    }
}
