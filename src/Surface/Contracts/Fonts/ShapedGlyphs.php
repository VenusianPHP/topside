<?php

namespace Surface\Contracts\Fonts;

/**
 * The glyphs of one run, ready for a graphics card: where each sits, and where its shape is.
 */
final readonly class ShapedGlyphs
{
    /**
     * @param string $encoding how the shapes are written, by the name the shader that reads them gives
     * @param float $units how many of the records' units are one em
     * @param list<ShapedPart> $parts one for each page the run's glyphs are on
     */
    public function __construct(
        public string $encoding,
        public float $units,
        public array $parts,
    ) {}
}
