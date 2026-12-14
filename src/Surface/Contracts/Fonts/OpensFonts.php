<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A text setting driver that opens a font in its library before any line is set in it, so a font the
 * library refuses is known when the application boots, not at the first line or frame that uses it.
 */
interface OpensFonts
{
    /**
     * Opens the face $font names in the library, with the loader the driver sets lines through; false
     * when the file is not there or the library refuses the face.
     */
    public function open(FontSource $font): bool;

    /**
     * Lets go of what open() opened for $font, so its loader can go offline.
     */
    public function close(FontSource $font): void;
}
