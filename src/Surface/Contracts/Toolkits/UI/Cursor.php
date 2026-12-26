<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

enum Cursor: string
{
    case DEFAULT = 'default';
    case POINTER = 'pointer';
    case TEXT = 'text';
    case RESIZE_HORIZONTAL = 'resize-horizontal';
    case RESIZE_VERTICAL = 'resize-vertical';
    case NOT_ALLOWED = 'not-allowed';

    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid cursor [{$value}]: expected default, pointer, text, resize-horizontal, resize-vertical or not-allowed.");
        }

        return $parsed;
    }
}
