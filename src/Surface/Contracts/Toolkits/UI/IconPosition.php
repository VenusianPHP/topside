<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

/**
 * Which side of a button's label its icon is on, in the direction the text reads.
 */
enum IconPosition: string
{
    case LEADING = 'leading';
    case TRAILING = 'trailing';

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid icon position [{$value}]: expected leading or trailing.");
        }

        return $parsed;
    }
}
