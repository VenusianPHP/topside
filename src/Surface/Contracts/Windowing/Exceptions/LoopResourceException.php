<?php

namespace Surface\Contracts\Windowing\Exceptions;

use RuntimeException;

/**
 * A windowing library's loop resource could not be made, or could not do its part on the loop.
 */
class LoopResourceException extends RuntimeException
{
    public static function descriptorRequired(string $library): static
    {
        return new static("{$library} sleeps inside its own wait, so its loop resource needs the loop's descriptor to wake for it. None was given.");
    }

    public static function descriptorUnwatchable(string $library, int $descriptor): static
    {
        return new static("{$library} could not watch the loop's descriptor [{$descriptor}], so it would sleep through the loop's own wakes.");
    }
}
