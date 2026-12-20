<?php

namespace Surface\Fonts;

use Voyager\NutsAndBolts\Manager;

/**
 * The text setting drivers by painting library name. Topside holds none of its own: a painting
 * library's package adds its driver with extend(), and the driver asked is the one
 * config.painting.default names, so text is set by the library that paints it. A painting library
 * with no font engine adds no driver; its text is set by the library config.painting.text names,
 * whose own painter then makes each run into the mask the painting library lays down.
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
