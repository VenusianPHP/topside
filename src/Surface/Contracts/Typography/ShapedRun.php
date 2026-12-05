<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\ShapedMemory;

/** What a shaper made of a stretch of a paragraph. It owns its memory, which lasts as long as the run is held. */
interface ShapedRun
{
    /** The first byte of the paragraph it was shaped from. */
    public function from(): int;

    /** The byte of the paragraph after the last it was shaped from. */
    public function to(): int;

    /** How many glyphs. */
    public function count(): int;

    /** Where the glyphs, their clusters, advances and offsets lie. */
    public function memory(): ShapedMemory;
}
