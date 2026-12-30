<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A buffer as one compute uses it. A buffer given bare is one the shader writes.
 */
final readonly class BufferBinding
{
    public function __construct(
        public Buffer $buffer,
        public BufferUse $use = BufferUse::WRITE,
    ) {}
}
