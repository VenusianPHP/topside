<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A text setting driver whose library breaks text into lines itself. A library with no call that
 * wraps text has a driver without this contract, and sets lines only.
 */
interface SetsParagraphs
{
    /**
     * The UTF-8 $text set in the face $font names, at $size, into lines no wider than $width, each
     * aligned across it as $align says; a line break in the text ends a line. Null when the library
     * refuses the text or the font does not open in it.
     */
    public function paragraph(string $text, FontSource $font, float $size, float $width, TextAlign $align = TextAlign::LEFT): ?SetParagraph;
}
