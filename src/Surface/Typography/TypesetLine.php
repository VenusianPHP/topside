<?php

namespace Surface\Typography;

use Surface\Contracts\NutsAndBolts\GlyphRun;

/** One line of typeset text, in drawing units from the text's top-left, y down, and the runs drawn on it. */
readonly class TypesetLine
{
    /** @param list<GlyphRun> $runs */
    public function __construct(
        public float $top,
        public float $baseline,
        public float $height,
        public float $left,
        public float $width,
        public array $runs,
    ) {}
}
