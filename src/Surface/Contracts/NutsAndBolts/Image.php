<?php

namespace Surface\Contracts\NutsAndBolts;

use Surface\Contracts\Images\ImageException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/**
 * A picture that is pixels: the operand Painter::image() takes, as a GlyphRun is the operand glyphs() takes. Its size
 * and its pixels do not change.
 *
 * For as long as it lives, the same call answers memory with the same owner: pixels() with the same formats, part()
 * with the same part and formats.
 */
interface Image
{
    /** @return array{int, int} Its width and height in pixels, each 1 or more. */
    public function size(): array;

    /**
     * The image's pixels, top row first, rows packed, in one of $formats; null when it gives none of them. The memory
     * is not written and does not move while its owner is held.
     *
     * @throws ImageException When the memory for them cannot be had.
     */
    public function pixels(FormatSpec ...$formats): ?PixelMemory;

    /**
     * As pixels(), for the part alone, in memory of its own: its first pixel is the part's, its rows are packed, and
     * no pixel outside the part lies in it.
     *
     * @throws ImageException As pixels(), and when the part is not inside the image.
     */
    public function part(int $x, int $y, int $width, int $height, FormatSpec ...$formats): ?PixelMemory;
}
