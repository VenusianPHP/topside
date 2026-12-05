<?php

namespace Surface\Contracts\Engines;

/** What a draw list can ask of a GlyphEngine for its glyph runs. An engine that is not a GlyphEngine is never asked. */
enum GlyphCapability: string implements EngineCapability
{
    /** Glyph runs: the engine draws them. */
    case RUNS = 'glyph-runs';

    /** A paint painted through a coverage mask: a glyph run drawn from its mask. */
    case MASKS = 'glyph-masks';
}
