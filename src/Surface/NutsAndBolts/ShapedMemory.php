<?php

namespace Surface\NutsAndBolts;

/**
 * Where a shaper's answer lies. Each field is the address of its first value and the bytes from one glyph's value to
 * the next, so values laid side by side or apart, in records of any size, are read where they lie. Glyph numbers and
 * clusters are 32-bit unsigned integers, a cluster being the byte of the text the glyph came from; advances and
 * offsets are 32-bit signed integers, $unit of them making one drawing unit, y up. All in the machine's byte order.
 * The memory does not change and does not move while $owner is held.
 */
readonly class ShapedMemory
{
    public function __construct(
        public int $count,          // how many glyphs
        public int $glyphs,
        public int $glyphStep,
        public int $clusters,
        public int $clusterStep,
        public int $xAdvances,
        public int $xAdvanceStep,
        public int $yAdvances,
        public int $yAdvanceStep,
        public int $xOffsets,
        public int $xOffsetStep,
        public int $yOffsets,
        public int $yOffsetStep,
        public int $unit,           // how many of the integers make one drawing unit
        public object $owner,       // kept so the memory outlives its reader
    ) {}
}
