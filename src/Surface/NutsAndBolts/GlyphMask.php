<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\Typography\MaskDepth;

/**
 * Coverage of one glyph or of a whole run: $height rows of $width pixels, $stride bytes from one row to the next, each
 * pixel as $depth says. $left and $top are how far its top-left pixel lies from the origin, in pixels, y down. $full is
 * the byte value that is full coverage: 255 in everything the rasterizer makes, and what the font says in the pixels a
 * face hands over. A face's mask is lent: it holds until that face is next asked for a glyph. Any other does not
 * change and does not move while $owner is held.
 */
readonly class GlyphMask
{
    public function __construct(
        public int $address,
        public int $width,
        public int $height,
        public int $stride,
        public int $left,
        public int $top,
        public MaskDepth $depth,
        public int $full,
        public object $owner,     // kept so the memory outlives its reader
    ) {}
}
