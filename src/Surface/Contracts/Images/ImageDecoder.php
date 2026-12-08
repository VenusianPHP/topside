<?php

namespace Surface\Contracts\Images;

use Surface\Engines\PixelMemory;

/** Reads an image file into pixels, with its own library. */
interface ImageDecoder
{
    /**
     * The pixels of the file at an absolute path, top row first, in one of the four 32-bit formats an image holds:
     * whichever this decoder's library holds them in. The memory is not written again, and lives as long as the object
     * answered.
     *
     * @throws ImageException When the file cannot be opened, is no image this decoder reads, is one its library
     *                        refuses, or the memory cannot be had.
     */
    public function decode(string $path): PixelMemory;
}
