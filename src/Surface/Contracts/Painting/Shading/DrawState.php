<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What a draw of a caller's own shader does with depth and with the way its triangles face. With
 * nothing given it is a draw as every draw was before: no depth test, no depth written, no triangle
 * left out.
 */
final readonly class DrawState
{
    /**
     * @param DepthCompare $depth how the draw's depth is compared with what the target holds
     * @param bool $writes_depth whether the draw's depth is kept where it passes
     * @param CullMode $cull which triangles are left out
     * @param Winding $front the order a triangle's corners run in when it faces the viewer
     */
    public function __construct(
        public DepthCompare $depth = DepthCompare::ALWAYS,
        public bool $writes_depth = false,
        public CullMode $cull = CullMode::NONE,
        public Winding $front = Winding::COUNTER_CLOCKWISE,
    ) {}

    /**
     * Whether the draw needs a target that has depth.
     */
    public function usesDepth(): bool
    {
        return ($this->depth !== DepthCompare::ALWAYS) || $this->writes_depth;
    }

    /**
     * Whether the draw is as every draw was before: nothing of it needs a painter that reads a state.
     */
    public function plain(): bool
    {
        return !$this->usesDepth() && ($this->cull === CullMode::NONE);
    }
}
