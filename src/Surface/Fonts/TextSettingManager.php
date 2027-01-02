<?php

namespace Surface\Fonts;

use Voyager\NutsAndBolts\Manager;

/**
 * The text setting drivers by name. Topside holds none of its own: a package adds its driver with
 * extend(). A painting library's package adds it under that library's name, and the driver asked is the
 * one config.painting.default names, so text is set by the library that paints it. A painting library
 * with no font engine adds no driver; its text is set by the driver config.painting.text names, which a
 * package that paints nothing may have added.
 */
class TextSettingManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        $paints = $this->config['painting.default'] ?? null;

        return (!is_null($paints) && isset($this->customCreators[$paints]))
            ? $paints
            : ($this->config['painting.text'] ?? $paints);
    }
}
