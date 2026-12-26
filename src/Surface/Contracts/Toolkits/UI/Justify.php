<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

/**
 * Where a column or a row holds its children along its axis when it is longer than they are: at
 * its start, in its middle, or at its end. The children stay together, in their order.
 */
enum Justify: string
{
    case START = 'start';
    case CENTER = 'center';
    case END = 'end';

    public static function parse(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_null($value)) {
            return self::START;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid justify [{$value}]: expected start, center, or end.");
        }

        return $parsed;
    }
}
