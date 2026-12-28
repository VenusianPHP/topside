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

    /** Both: Return and Escape press the same button, for a dialog whose safe answer is to do nothing. */
    case DEFAULT_CANCEL = 'default-cancel';

    public function isDefault(): bool
    {
        return $this === self::DEFAULT || $this === self::DEFAULT_CANCEL;
    }

    public function isCancel(): bool
    {
        return $this === self::CANCEL || $this === self::DEFAULT_CANCEL;
    }

    public static function parse(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_null($value)) {
            return self::NORMAL;
        }

        return self::tryFrom(strtolower(trim($value)))
            ?? throw new InvalidArgumentException("Invalid button role [{$value}]: expected normal, default, cancel, or default-cancel.");
    }
}
