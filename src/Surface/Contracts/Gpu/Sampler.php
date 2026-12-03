<?php

namespace Surface\Contracts\Gpu;

/** How a texture is read in a shader, made by a device. */
interface Sampler
{
    public function release(): void;
}
