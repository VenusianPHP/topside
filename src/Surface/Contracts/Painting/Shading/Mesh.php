<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * Packed data a painter uploaded, in the layout it was given with.
 */
interface Mesh
{
    public function layout(): VertexLayout;

    /**
     * How many records it holds.
     */
    public function count(): int;
}
