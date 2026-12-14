<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\GlyphRun;

/**
 * Text a library set into lines no wider than a width, measured by that library. The library broke
 * the text into its lines, stacked them and aligned each across the width; the painter of the same
 * library lays the text out again at that width as it draws. An app places it by its measures: its
 * box is width() wide and height() tall, and its first baseline sits ascent() below the top.
 */
interface SetParagraph extends GlyphRun
{
    /**
     * The width the lines were filled to.
     */
    public function width(): float;

    /**
     * How each line sits across the width.
     */
    public function align(): TextAlign;

    /**
     * From the top of the first line to the bottom of the last, at the text's size.
     */
    public function height(): float;

    /**
     * How many lines the library set the text in.
     */
    public function lines(): int;

    /**
     * How far the first line's baseline sits below the top of the paragraph's box.
     */
    public function ascent(): float;
}
