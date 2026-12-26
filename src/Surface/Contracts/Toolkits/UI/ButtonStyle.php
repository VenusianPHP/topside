<?php

namespace Surface\Contracts\Toolkits\UI;

use InvalidArgumentException;

/**
 * How a button is drawn: the toolkit's own push button, a button with no border of its own
 * (its label and icon alone, over whatever background its style gives it), text that reads as a
 * link, or the toolkit's round help button.
 */
enum ButtonStyle: string
{
    case PUSH = 'push';
    case BORDERLESS = 'borderless';
    case LINK = 'link';
    case HELP = 'help';

    public static function parse(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_null($value)) {
            return self::PUSH;
        }

        $parsed = self::tryFrom(strtolower(trim($value)));
        if (is_null($parsed)) {
            throw new InvalidArgumentException("Invalid button style [{$value}]: expected push, borderless, link, or help.");
        }

        return $parsed;
    }
}
