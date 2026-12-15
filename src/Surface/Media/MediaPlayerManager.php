<?php

namespace Surface\Media;

use Voyager\NutsAndBolts\Manager;
use Surface\Contracts\Media\PlaysMedia;

/**
 * The media players by name. Topside holds none of its own: a library's package adds its driver with
 * extend(). config.media.player names the one the application uses.
 */
class MediaPlayerManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['media.player'];
    }

    /**
     * Whether a package added a driver by this name.
     */
    public function registered(string $name): bool
    {
        return isset($this->customCreators[$name]);
    }

    /**
     * A player of its own, where driver() answers the same one each time: each plays one source.
     */
    public function player(string $name): PlaysMedia
    {
        return $this->createDriver($name);
    }
}
