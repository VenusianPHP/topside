<?php

namespace Surface\Contracts\Gpu;

/** A shader a device made from its code. */
interface Shader
{
    public function release(): void;
}
