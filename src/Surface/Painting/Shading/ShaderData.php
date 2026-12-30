<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\Data;
use Surface\Contracts\Painting\Shading\DataFormat;

/**
 * Whole numbers a shader painter's package uploaded, and what it answered for them.
 */
final class ShaderData implements Data
{
    public function __construct(
        public readonly mixed $native,
        private readonly DataFormat $format,
        private readonly int $width,
        private readonly int $height,
    ) {}

    public function format(): DataFormat
    {
        return $this->format;
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }
}
