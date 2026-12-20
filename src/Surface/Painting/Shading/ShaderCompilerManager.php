<?php

namespace Surface\Painting\Shading;

use Voyager\NutsAndBolts\Manager;

/**
 * The shader compilers by name. Topside holds none of its own: a library's package adds its driver
 * with extend(). config.painting.compilers names the ones the application uses, in the order it
 * prefers them.
 */
class ShaderCompilerManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['painting.compilers'][0] ?? null;
    }

    /**
     * Whether a package added a driver by this name.
     */
    public function registered(string $name): bool
    {
        return isset($this->customCreators[$name]);
    }
}
