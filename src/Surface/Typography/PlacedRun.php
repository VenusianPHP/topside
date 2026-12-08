<?php

namespace Surface\Typography;

use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;

/** A run of one line, with the bytes of the text it holds, its paint and its place on the line. */
readonly class PlacedRun
{
    /**
     * @param Paint|null $paint its span's; null for the paint the text is drawn in
     * @param int $from the first byte of the text it holds
     * @param int $to the byte after its last; it holds whole clusters
     * @param float $left where it starts on its line, in drawing units from the text's left
     * @param float $advance how far it advances, in drawing units
     * @param ShapedRun $shaped what its glyphs came from
     * @param int $base its paragraph's first byte: a byte of the text less this is a byte of $shaped
     */
    public function __construct(
        public GlyphRun $run,
        public ?Paint $paint,
        public int $from,
        public int $to,
        public float $left,
        public float $advance,
        public TextDirection $direction,
        public ShapedRun $shaped,
        public int $base,
    ) {}
}
