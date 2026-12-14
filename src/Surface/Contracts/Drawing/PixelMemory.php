<?php

namespace Surface\Contracts\Drawing;

/**
 * Pixel memory a host lends. The host owns it, and it is valid until the surface's generation changes.
 * PHP never reads through the address.
 */
final readonly class PixelMemory
{
    /**
     * @param int $address the first byte of the first row
     * @param int $pitch bytes from the start of one row to the start of the next
     */
    public function __construct(
        public int $address,
        public int $pitch,
    ) {}
}
