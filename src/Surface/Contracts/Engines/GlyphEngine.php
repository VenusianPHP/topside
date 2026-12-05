<?php

namespace Surface\Contracts\Engines;

/** An engine that draws glyph runs: what an Engine implements as well. Its reader is a GlyphReader. */
interface GlyphEngine
{
    /** Yes to RUNS. MASKS is the question: without it a run is drawn from its outline, and one with none is left out. */
    public function supportsGlyphs(GlyphCapability $capability): bool;
}
