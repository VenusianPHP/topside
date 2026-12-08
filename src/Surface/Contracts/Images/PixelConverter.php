<?php

namespace Surface\Contracts\Images;

use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** Writes 32-bit pixels again in another 32-bit format, whole or a part, and keeps their alpha. */
interface PixelConverter
{
    /** Whether this driver reads $from and writes $to. */
    public function converts(FormatSpec $from, FormatSpec $to): bool;

    /**
     * The pixels of $from inside the rect, in $to, top row first, rows packed, in memory the driver allocates, which
     * lives as long as the object answered.
     *
     * @throws ImageException When the pair is one this driver does not convert, the rect is empty or not inside
     *                        $from, or the memory cannot be had.
     */
    public function convert(PixelMemory $from, FormatSpec $to, int $x, int $y, int $width, int $height): PixelMemory;
}
