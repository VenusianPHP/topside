<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A picture a painter holds where its shaders can read it: a copy of the frame so far, or a target
 * of the painter's own that was drawn into.
 */
interface Texture
{
    public function width(): int;

    public function height(): int;
}
