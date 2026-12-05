<?php

namespace Surface\Contracts\Typography;

use RuntimeException;

/**
 * Every refusal of the typography component and of its drivers: a request no driver answers, a font that cannot be
 * read, text that is not UTF-8, a size or a width out of range, memory that cannot be what it says.
 */
class TypographyException extends RuntimeException
{
    /**
     * The refusal of a manager asked for a driver no package registered.
     *
     * @param list<string> $registered
     */
    public static function notRegistered(string $role, string $driver, array $registered): self
    {
        return new self("No {$role} driver is registered as '{$driver}'. Registered: ".(implode(', ', $registered) ?: 'none').'.');
    }

    /** The refusal of a manager whose config names no driver. */
    public static function noDriverNamed(string $role, string $key, array $registered): self
    {
        return new self("No {$role} driver is named in {$key}. Registered: ".(implode(', ', $registered) ?: 'none').'.');
    }
}
