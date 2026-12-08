<?php

namespace Surface\Typography;

use Surface\Contracts\NutsAndBolts\GlyphRun;

/** One line of typeset text, in drawing units from the text's top-left, y down, and the runs drawn on it. */
readonly class TypesetLine
{
    /** @var list<GlyphRun> Its placed runs' glyph runs, in the same order. */
    public array $runs;

    /**
     * @param list<PlacedRun> $placed its runs in the order they are drawn, left to right
     * @param int $from the first byte of the text it holds; its paragraph's, for a line with no characters
     * @param int $to the byte after its last
     */
    public function __construct(
        public float $top,
        public float $baseline,
        public float $height,
        public float $left,
        public float $width,
        public array $placed,
        public int $from,
        public int $to,
    ) {
        $this->runs = array_map(static fn (PlacedRun $placed): GlyphRun => $placed->run, $placed);
    }
}
