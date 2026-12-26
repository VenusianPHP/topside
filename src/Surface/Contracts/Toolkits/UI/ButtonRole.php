<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

/**
 * What a button is for in its dialog or window. Return presses the default button and Escape the cancel
 * button, as a click would.
 */
enum ButtonRole: string
{
    case NORMAL = 'normal';
    case DEFAULT = 'default';
    case CANCEL = 'cancel';

    public static function parse(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_null($value)) {
            return self::NORMAL;
        }

        return self::tryFrom(strtolower(trim($value)))
            ?? throw new InvalidArgumentException("Invalid button role [{$value}]: expected normal, default, or cancel.");
    }
}
