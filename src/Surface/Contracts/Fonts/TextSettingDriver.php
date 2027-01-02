<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A package setting text. A painting library's own sets the lines that library's painter draws. One that
 * is to set text for painters that draw with shaders is a SuppliesGlyphShapes.
 */
interface TextSettingDriver
{
    /**
     * The UTF-8 $text set on one line in the face $font names, at $size; null when the library
     * refuses the text or the font does not open in it.
     */
    public function line(string $text, FontSource $font, float $size): ?SetLine;
}
