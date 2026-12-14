<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

enum TextAlign: string
{
    case LEFT = 'left';
    case CENTER = 'center';
    case RIGHT = 'right';

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid textAlign [{$value}]: expected left, center, or right.");
        }

        return $parsed;
    }
}
