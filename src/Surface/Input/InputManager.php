<?php

namespace Surface\Input;

use Voyager\NutsAndBolts\Manager;

/**
 * The input drivers by library name. Topside holds none of its own: a library's package adds its
 * driver with extend(). Which one a device uses is chosen by Input, from config.input or from the
 * library of the window being watched, so the manager names no default.
 */
class InputManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return null;
    }

    /**
     * Whether a package added a driver by this name.
     */
    public function registered(string $name): bool
    {
        return isset($this->customCreators[$name]);
    }
}
