<?php

namespace Venusian\Topside\Tests\Fakes\Engines;

use Surface\Contracts\Engines\GlyphEngine;
use Surface\Contracts\Engines\GlyphCapability;

/** The fake driver as an engine that draws glyph runs: yes to RUNS, and to MASKS only when a test says so. */
class FakeGlyphEngine extends FakeEngine implements GlyphEngine
{
    public bool $masks = false;

    public function supportsGlyphs(GlyphCapability $capability): bool
    {
        return match ($capability) {
            GlyphCapability::RUNS => true,
            GlyphCapability::MASKS => $this->masks,
        };
    }
}
