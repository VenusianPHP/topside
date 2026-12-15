<?php

namespace Surface\Muxing;

use Voyager\NutsAndBolts\Manager;

/**
 * The pixel converters by name. Topside holds none of its own: a library's package adds its driver
 * with extend(). config.muxing.drivers names the ones the application uses, in the order it prefers
 * them.
 */
class PixelMuxerManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['muxing.drivers'][0] ?? null;
    }

    /**
     * Whether a package added a driver by this name.
     */
    public function registered(string $name): bool
    {
        return isset($this->customCreators[$name]);
    }
}
