<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * Index data a painter uploaded: which of a mesh's records make each triangle.
 */
interface Indices
{
    public function format(): IndexFormat;

    /**
     * How many indices it holds.
     */
    public function count(): int;
}
