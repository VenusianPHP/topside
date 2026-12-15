<?php

namespace Surface\Media;

use Voyager\NutsAndBolts\Manager;
use Surface\Contracts\Media\PlaysSamples;

/**
 * The sound outputs by name. Topside holds none of its own: a library's package adds its driver with
 * extend(). config.media.output names the one that is joined to config.media.decoder.
 */
class SoundOutputManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['media.output'];
    }

    /**
     * Whether a package added a driver by this name.
     */
    public function registered(string $name): bool
    {
        return isset($this->customCreators[$name]);
    }

    /**
     * An output of its own, where driver() answers the same one each time: each source is paused by itself.
     */
    public function output(string $name): PlaysSamples
    {
        return $this->createDriver($name);
    }
}
