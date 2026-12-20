<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\Texture;

/**
 * A target a shader painter's package made, which its shaders can also read.
 */
final class ShaderTexture implements Texture
{
    public function __construct(
        public readonly mixed $native,
        private readonly int $width,
        private readonly int $height,
    ) {}

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }
}
