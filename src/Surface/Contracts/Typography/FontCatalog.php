<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

/** Finds faces: the one a request names, and the one to fall back on for a character it lacks. */
interface FontCatalog
{
    /**
     * The face that best answers the request: the first family asked for that the catalog has, then the nearest
     * weight, then the slant.
     *
     * @throws TypographyException When the catalog has none of the families asked for, naming the families it has.
     */
    public function match(FontRequest $request): FontSource;

    /** The face that has a glyph for the codepoint after $skip earlier ones that have, in the request's order; null when there is none. */
    public function covering(FontRequest $request, int $codepoint, int $skip = 0): ?FontSource;

    /**
     * The family, weight and slant the face's own tables declare.
     *
     * @throws TypographyException When the source cannot be read, with its key.
     */
    public function describe(FontSource $source): FontRequest;
}
