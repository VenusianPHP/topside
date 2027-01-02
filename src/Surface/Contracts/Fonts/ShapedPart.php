<?php

namespace Surface\Contracts\Fonts;

/**
 * The glyphs of a run whose shapes are on one page. Each is a record of 32 bytes, little-endian, in the
 * units ShapedGlyphs names, with x to the right and y down from the baseline:
 *
 *     float x, y                      //  0: the glyph's origin, from the run's
 *     float left, top, right, bottom  //  8: the box around its shape, from the glyph's origin
 *     uint32 start                    // 24: where its shape starts on the page, as its shader counts
 *     uint32 spare                    // 28: the driver's own, which its shader is handed
 *
 * A glyph that draws nothing has no record.
 */
final readonly class ShapedPart
{
    public function __construct(
        public GlyphPage $page,
        public string $records,
    ) {}

    /**
     * How many bytes one glyph takes.
     */
    public static function stride(): int
    {
        return 32;
    }

    public function count(): int
    {
        return intdiv(strlen($this->records), self::stride());
    }
}
