<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\Buffer;

/**
 * A buffer a shader painter's package made, and what it answered for it.
 */
final class ShaderBuffer implements Buffer
{
    public function __construct(
        public readonly mixed $native,
        private readonly int $bytes,
    ) {}

    public function bytes(): int
    {
        return $this->bytes;
    }
}
