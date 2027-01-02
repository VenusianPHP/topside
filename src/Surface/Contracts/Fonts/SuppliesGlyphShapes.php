<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Painting\Shading\ShaderSet;

/**
 * A text setting driver whose runs a graphics card can draw. It hands over the shape of each glyph as
 * bytes its own shader reads, so a painter that draws with shaders draws the run at any size and place
 * and no library makes a pixel of it. The package that adds it does not have to paint.
 *
 * shapes() is asked where the painter runs, which may be a painting thread or a worker process. The
 * driver is registered there too, by the providers it names.
 */
interface SuppliesGlyphShapes extends TextSettingDriver
{
    /**
     * The service providers a painting thread or worker process registers, so this driver is there.
     *
     * @return list<class-string<\Voyager\NutsAndBolts\ServiceProvider>>
     */
    public static function paintingSideProviders(): array;

    /**
     * The shader that reads this driver's shapes, in every language it ships: one that names the
     * encoding its shapes are written in. A painter takes it before the sets config names, so an
     * application's or an engine's shader for the same encoding is used in its place.
     */
    public function glyphShaders(): ShaderSet;

    /**
     * The glyphs of a run this driver set, and the pages their shapes are on; null when its library
     * refuses them. A run with nothing to draw, as one of spaces, has no parts.
     */
    public function shapes(GlyphRun $run): ?ShapedGlyphs;
}
