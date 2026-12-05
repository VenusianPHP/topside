<?php

namespace Surface\NutsAndBolts;

/**
 * A run as an engine reads it: $count glyph numbers, each a 32-bit unsigned integer, side by side at $glyphs; and the
 * same count of positions at $positions, each a 64-bit float x then y: the glyph's origin on its baseline, in drawing
 * units from the top-left of the typeset text, y down. All in the machine's byte order. The memory does not change
 * and does not move while $owner is held.
 */
readonly class GlyphMemory
{
    public function __construct(
        public int $glyphs,       // address of the glyph numbers
        public int $positions,    // address of the positions
        public int $count,
        public object $owner,     // kept so the memory outlives its reader
    ) {}
}
