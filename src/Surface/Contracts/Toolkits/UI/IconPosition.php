<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

/**
 * Where a button's icon is by its label: before or after it in the direction the text reads, or over it.
 */
enum IconPosition: string
{
    case LEADING = 'leading';
    case TRAILING = 'trailing';

    /**
     * Over the label and larger than its text, as on a toolbar. A color styled onto the button is the
     * icon's, and the label keeps the color of text.
     */
    case ABOVE = 'above';

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid icon position [{$value}]: expected leading, trailing, or above.");
        }

        return $parsed;
    }
}
