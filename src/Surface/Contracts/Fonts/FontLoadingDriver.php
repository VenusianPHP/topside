<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A library that opens a font file into memory it holds, for the package that draws or sets text
 * with that library.
 */
interface FontLoadingDriver
{
    public function bringOnline(): bool;

    public function takeOffline(): bool;

    public function online(): bool;

    /**
     * The face $source names, opened by this library: one object for each file, face and named instance until it
     * is released; null when the file is not there, the library is offline, or it refuses the face.
     */
    public function load(FontSource $source): ?LoadedFont;
}
