<?php

namespace Surface\Painting\Shading;

use OutOfRangeException;
use Surface\Contracts\Painting\Shading\Target;
use Surface\Contracts\Painting\Shading\Texture;
use Surface\Contracts\Painting\Shading\TargetShape;

/**
 * A target a shader painter's package made to a caller's shape, with what a draw binds to read
 * each of its colours and its depth.
 */
final class ShaderTarget implements Target
{
    /**
     * @param list<ShaderTexture> $colors
     */
    public function __construct(
        public readonly mixed $native,
        public readonly TargetShape $shape,
        private readonly array $colors,
        private readonly ?ShaderTexture $depth,
    ) {}

    public function width(): int
    {
        return $this->shape->width;
    }

    public function height(): int
    {
        return $this->shape->height;
    }

    public function color(int $index = 0): Texture
    {
        return $this->colors[$index]
            ?? throw new OutOfRangeException("The target holds ".count($this->colors)." colours, and none at index {$index}.");
    }

    public function depth(): ?Texture
    {
        return $this->depth;
    }

    /**
     * Whether the texture is one of this target's own.
     */
    public function holds(Texture $texture): bool
    {
        return ($texture === $this->depth) || in_array($texture, $this->colors, true);
    }
}
