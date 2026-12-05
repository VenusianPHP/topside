<?php

namespace Surface\Contracts\Graphics;

use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Paint;

/**
 * A reader that draws glyph runs, beside PictureReader: a reader that draws them implements both. A picture replayed
 * onto a reader that is not one passes its runs over and makes every other call.
 */
interface GlyphReader
{
    /** A glyph run painted with $paint, as the recorder keeps it. */
    public function glyphs(GlyphRun $run, Paint $paint): void;
}
