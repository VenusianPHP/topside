<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

/** Finds faces: the one a request names, and the one to fall back on for a character it lacks. */
interface FontCatalog
{
    /**
     * The face that best answers the request at a size: of the first family asked for that the catalog has, the face
     * whose nearest size is nearest the size, a face that scales having every size, then the one of the nearest
     * weight, then of the slant.
     *
     * @param float $size the font's size, in pixels per em
     *
     * @throws TypographyException When the catalog has none of the families asked for, naming the families it has, or
     *                             the size is not a finite number above 0.
     */
    public function match(FontRequest $request, float $size): FontSource;

    /**
     * The face that has a glyph for the codepoint after $skip earlier ones that have, ranked by the families asked for
     * in order, then every other family, then within a family as match() ranks its faces; null when there is none.
     *
     * @param float $size the font's size, in pixels per em
     *
     * @throws TypographyException When the size is not a finite number above 0, the codepoint lies outside 0 to
     *                             0x10FFFF, or $skip is below 0.
     */
    public function covering(FontRequest $request, float $size, int $codepoint, int $skip = 0): ?FontSource;

    /**
     * The family, weight and slant the face's own tables declare.
     *
     * @throws TypographyException When the source cannot be read, with its key.
     */
    public function describe(FontSource $source): FontRequest;
}
