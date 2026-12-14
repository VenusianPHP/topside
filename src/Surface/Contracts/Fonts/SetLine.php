<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\GlyphRun;

/**
 * A line of text a library set, measured by that library. An app places it by its measures: the
 * baseline sits ascent() below the top of the line's box, and the box is advance() wide.
 */
interface SetLine extends GlyphRun
{
    /**
     * How far the line moves along its baseline, at its size.
     */
    public function advance(): float;

    /**
     * How far the font rises above the baseline, at its size.
     */
    public function ascent(): float;

    /**
     * How far the font drops below the baseline, at its size.
     */
    public function descent(): float;
}
