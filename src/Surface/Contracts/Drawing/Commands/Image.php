<?php

namespace Surface\Contracts\Drawing\Commands;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;

/**
 * Premultiplied pixel data carried by address. Its memory must not change while a buffer holds it.
 */
interface Image
{
    public function width(): int;

    public function height(): int;

    public function format(): PixelFormat;

    public function memory(): PixelMemory;
}
