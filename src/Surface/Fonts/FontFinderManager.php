<?php

namespace Surface\Fonts;

use Voyager\NutsAndBolts\Manager;

/**
 * The font finders by driver name. Topside holds none of its own: a library's package adds its
 * driver with extend(), and config.fonts.finders.default names the one that is asked.
 */
class FontFinderManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['fonts.finders.default'] ?? null;
    }
}
