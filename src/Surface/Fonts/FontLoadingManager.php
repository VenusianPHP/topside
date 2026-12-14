<?php

namespace Surface\Fonts;

use Voyager\NutsAndBolts\Manager;

/**
 * The font loading drivers by library name. Topside holds none of its own and names no default: a
 * library's package adds its driver with extend(), and the package that draws or sets text with a
 * library asks for that library's driver by name.
 */
class FontLoadingManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return null;
    }
}
