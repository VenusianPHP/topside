<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\Mesh;
use Surface\Contracts\Painting\Shading\VertexLayout;

/**
 * Packed data a shader painter's package uploaded, and what it answered for it.
 */
final class ShaderMesh implements Mesh
{
    public function __construct(
        public readonly mixed $native,
        private readonly VertexLayout $layout,
        private readonly int $count,
    ) {}

    public function layout(): VertexLayout
    {
        return $this->layout;
    }

    public function count(): int
    {
        return $this->count;
    }
}
