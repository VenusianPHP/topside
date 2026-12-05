<?php

namespace Surface\Typography;

use Surface\Contracts\Toolkits\Styling\TextAlignment;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;

/** The typography component's face: Typography::font('body'), Typography::set($text, $font). */
class Typography
{
    /**
     * The named font from typography.fonts, or the default one.
     *
     * @throws TypographyException When it cannot be made: see FontRegistry::font().
     */
    public static function font(?string $name = null): Font
    {
        /** @var FontRegistry $fonts */
        $fonts = app('typography');

        return $fonts->font($name);
    }

    /**
     * The text laid out in the font: measure it, then draw its runs.
     *
     * @param string $language a BCP 47 tag; 'und' when the text's language is not known
     * @param float|null $width the width lines end before; null for a paragraph on one line
     * @param TextAlignment|null $alignment null for the start of a line in the paragraph's direction
     * @param TextDirection $direction the paragraphs' direction
     *
     * @throws TypographyException When it cannot be set: see TextSetter::set().
     */
    public static function set(
        string $text,
        Font $font,
        string $language = 'und',
        ?float $width = null,
        ?TextAlignment $alignment = null,
        TextDirection $direction = TextDirection::LEFT_TO_RIGHT,
    ): TypesetText {
        /** @var TextSetter $setter */
        $setter = app('typography.setter');

        return $setter->set($text, $font, $language, $width, $alignment, $direction);
    }
}
