<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Fonts\GlyphPage;
use Surface\Contracts\Painting\Shading\Mesh;

/**
 * What a shader painter keeps for a run: each part's glyphs as the card holds them, and the page their
 * shapes are on. It is made once for a run, which is then drawn from it at any size and place.
 */
final readonly class UploadedGlyphs
{
    /**
     * @param float $scale takes the records' units to the run's own, its font size over the units in an em
     * @param list<array{page: GlyphPage, mesh: Mesh}> $parts
     */
    public function __construct(
        public string $encoding,
        public float $scale,
        public array $parts,
    ) {}
}
