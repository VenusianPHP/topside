<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;

/**
 * Coverage from a glyph: an outline turned into pixels, a font's pixels brought to a scale, and coverage joined in one
 * image. It keeps nothing: each call reads the memory it is handed and answers memory it owns. Every step that visits
 * a pixel is a rasterizer's.
 */
interface Rasterizer
{
    /**
     * One glyph's coverage by exact area, by the outline's own fill rule, one byte a pixel, with the glyph's origin
     * $phase quarters of a device pixel right of a whole one; its left and top are from that whole pixel.
     *
     * @return GlyphMask|null null for a glyph that covers nothing
     *
     * @throws TypographyException When $pixelsPerEm is not a finite number above 0, $phase is not 0 to 3, or the
     *                             outline cannot be what its layout says.
     */
    public function cover(OutlineMemory $outline, float $pixelsPerEm, int $phase): ?GlyphMask;

    /**
     * A face's pixels at a pixel scale, one byte a pixel: each of the font's pixels covers the device pixels whose
     * centers fall in its square, and each value v is brought to (v * 255 + full / 2) / full in whole numbers, so the
     * answer's full is 255.
     *
     * @return GlyphMask|null null when no pixel is covered
     *
     * @throws TypographyException When $scale is not a finite number above 0, or $pixels is not one byte a pixel.
     */
    public function enlarge(GlyphMask $pixels, float $scale): ?GlyphMask;

    /**
     * An image of that size and depth with no coverage in it, its left and top 0.
     *
     * @throws TypographyException When a size is below 0 or too large.
     */
    public function image(int $width, int $height, MaskDepth $depth): GlyphMask;

    /**
     * Adds the coverage into the image, its left and top counted from pixel ($x, $y) of the image, each pixel's sum
     * held at full coverage; in an image of FOUR_BYTES each byte is written. Pixels outside the image are passed over.
     */
    public function add(GlyphMask $image, GlyphMask $coverage, int $x, int $y): void;
}
