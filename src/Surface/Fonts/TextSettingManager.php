<?php

namespace Surface\Fonts;

use Voyager\NutsAndBolts\Manager;

/**
 * The text setting drivers by painting library name. Topside holds none of its own: a painting
 * library's package adds its driver with extend(), and the driver asked is the one
 * config.painting.default names, so text is always set by the library that paints it.
 */
class TextSettingManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['painting.default'] ?? null;
    }
}
