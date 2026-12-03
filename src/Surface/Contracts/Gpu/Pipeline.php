<?php

namespace Surface\Contracts\Gpu;

/** A pipeline a device made: the shaders and the fixed state of a draw. */
interface Pipeline
{
    public function release(): void;
}
