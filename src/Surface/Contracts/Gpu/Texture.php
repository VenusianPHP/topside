<?php

namespace Surface\Contracts\Gpu;

/** A texture a device made. */
interface Texture
{
    /** @return array{int, int} width and height in pixels */
    public function size(): array;

    public function format(): TextureFormat;

    public function release(): void;
}
