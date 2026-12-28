<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

use Surface\Contracts\Windowing\Appearance;

/**
 * A window is drawn light where it was dark, or dark where it was light: it was given another appearance, or
 * it follows the system and the person changed that.
 */
final readonly class WindowAppearanceChanged
{
    /**
     * @param Appearance $shown LIGHT or DARK, never SYSTEM
     */
    public function __construct(
        public string $window,
        public Appearance $shown,
    ) {}
}
