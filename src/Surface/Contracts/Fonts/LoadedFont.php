<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A font face opened by a library, held in the library's memory.
 */
interface LoadedFont
{
    /**
     * The file and face it was opened from, the file resolved.
     */
    public function source(): FontSource;

    public function loaded(): bool;

    /**
     * The library's own handle to the opened face, as its calls take it; null once released.
     */
    public function native(): mixed;

    /**
     * Closes the face in its library. A released font answers no handle and is never opened again.
     */
    public function release(): static;
}
