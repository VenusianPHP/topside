<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\Indices;
use Surface\Contracts\Painting\Shading\IndexFormat;

/**
 * Index data a shader painter's package uploaded, and what it answered for it.
 */
final class ShaderIndices implements Indices
{
    public function __construct(
        public readonly mixed $native,
        private readonly IndexFormat $format,
        private readonly int $count,
    ) {}

    public function format(): IndexFormat
    {
        return $this->format;
    }

    public function count(): int
    {
        return $this->count;
    }
}
