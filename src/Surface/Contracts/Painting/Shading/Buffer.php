<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * Bytes a painter keeps for its shaders where its library runs them. A compute shader reads and
 * writes it, and a draw's shader reads it.
 */
interface Buffer
{
    public function bytes(): int;
}
