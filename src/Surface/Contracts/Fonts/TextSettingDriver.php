<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A painting library's package setting text, so the line it sets is one that library's painter draws.
 */
interface TextSettingDriver
{
    /**
     * The UTF-8 $text set on one line in the face $font names, at $size; null when the library
     * refuses the text or the font does not open in it.
     */
    public function line(string $text, FontSource $font, float $size): ?SetLine;
}
