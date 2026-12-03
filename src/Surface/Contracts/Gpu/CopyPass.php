<?php

namespace Surface\Contracts\Gpu;

use Surface\Engines\PixelMemory;

/** A pass that copies memory onto the card. */
interface CopyPass
{
    /**
     * Copies $length bytes at $address into the buffer at $offset; the address is the caller's, read when the pass runs.
     * The length and the offset are multiples of four bytes, since some cards take data for a buffer in no other size.
     *
     * @throws GpuException When the length or the offset is not a multiple of four.
     */
    public function upload(int $address, int $length, Buffer $into, int $offset = 0): void;

    /**
     * Copies the pixels of $from into the texture with their top-left pixel at $x, $y, row by row at the memory's
     * stride, which is a whole number of pixels.
     *
     * @throws GpuException When the stride is not a whole number of pixels, the memory's byte order is not the
     *                      texture's, or it does not fit at that place.
     */
    public function pixels(PixelMemory $from, Texture $into, int $x = 0, int $y = 0): void;

    public function end(): void;
}
