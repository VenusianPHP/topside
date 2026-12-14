<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

enum Cursor: string
{
    case DEFAULT = 'default';
    case POINTER = 'pointer';

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid cursor [{$value}]: expected default or pointer.");
        }

        return $parsed;
    }
}
