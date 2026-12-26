<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

/**
 * How a picture is sized into the frame its layout gives it. FIT shows the whole picture at its
 * own shape, as large as the frame allows. FILL covers the whole frame at the picture's own
 * shape and crops what hangs over. STRETCH covers the frame by changing the picture's shape.
 * NONE draws the picture at its own size.
 *
 * Under every scaling but NONE the frame is the layout's to decide: the picture's own size does
 * not push its row, column or window wider.
 */
enum ImageScaling: string
{
    case FIT = 'fit';
    case FILL = 'fill';
    case STRETCH = 'stretch';
    case NONE = 'none';

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid image scaling [{$value}]: expected fit, fill, stretch, or none.");
        }

        return $parsed;
    }
}
