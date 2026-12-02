<?php

namespace Surface\Contracts\Targets;

use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

interface PixelMuxer
{
    /** Whether this driver reads $from and writes $to. */
    public function muxes(FormatSpec $from, FormatSpec $to): bool;

    /**
     * Memory for an image of that size in $format. The driver allocates it, and it lives as long as the object answered.
     *
     * @throws MuxException When the format is one this driver does not hold, or the width or the height is under one pixel.
     */
    public function memory(FormatSpec $format, int $width, int $height): PixelMemory;

    /**
     * Writes the pixels of $source inside each rect into $target, in $target's format. Both are the same size.
     *
     * @param list<array{int, int, int, int}> $rects x, y, width, height
     * @return list<array{int, int, int, int}> The rects written: each one given, grown to what $target's format can address.
     *
     * @throws MuxException When the pair is one this driver does not mux, the two differ in size, or a rect is empty or
     *                      lies outside the image.
     */
    public function mux(PixelMemory $source, PixelMemory $target, array $rects, Dither $dither): array;

    /**
     * One pixel of $memory as 0xRRGGBBAA, straight. For a check that reads a few chosen pixels.
     *
     * @throws MuxException When the point is outside the image, or the memory's format is one this driver does not hold.
     */
    public function pixel(PixelMemory $memory, int $x, int $y): int;
}
