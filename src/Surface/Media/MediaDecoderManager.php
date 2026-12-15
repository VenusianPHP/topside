<?php

namespace Surface\Media;

use Voyager\NutsAndBolts\Manager;
use Surface\Contracts\Media\DecodesMedia;

/**
 * The media decoders by name. Topside holds none of its own: a library's package adds its driver with
 * extend(). config.media.decoder names the one that is joined to config.media.output.
 */
class MediaDecoderManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config['media.decoder'];
    }

    /**
     * Whether a package added a driver by this name.
     */
    public function registered(string $name): bool
    {
        return isset($this->customCreators[$name]);
    }

    /**
     * A decoder of its own, where driver() answers the same one each time: each reads one source.
     */
    public function decoder(string $name): DecodesMedia
    {
        return $this->createDriver($name);
    }
}
