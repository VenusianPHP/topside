<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

enum Fill: string
{
    case NONE = 'none';
    case HORIZONTAL = 'horizontal';
    case VERTICAL = 'vertical';
    case BOTH = 'both';

    public static function parse(self|string|bool $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? self::BOTH : self::NONE;
        }

        $normalized = strtolower(trim($value));

        return match ($normalized) {
            '', 'both', 'true' => self::BOTH,
            'horizontal' => self::HORIZONTAL,
            'vertical' => self::VERTICAL,
            'none', 'false' => self::NONE,
            default => throw new InvalidArgumentException("Invalid fill value [{$value}]: expected horizontal, vertical, both, or none."),
        };
    }
}
