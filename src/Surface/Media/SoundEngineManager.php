<?php

namespace Surface\Media;

use Voyager\NutsAndBolts\Manager;

/**
 * The sound engines by name. Topside holds none of its own: a library's package adds its driver with
 * extend(). config.media.sounds names the one the application uses, and one serves every sound.
 */
class SoundEngineManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['media.sounds'];
    }

    /**
     * Whether a package added a driver by this name.
     */
    public function registered(string $name): bool
    {
        return isset($this->customCreators[$name]);
    }
}
