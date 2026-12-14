<?php

namespace Surface\Images;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Images\ImageBridge;

class ImageBridgeRepository
{
    public function __construct(
        protected FrameworkCore $app,
    ) {}

    public function bridge(?string $name = null): ?ImageBridge
    {
        $results = null;
        $name ??= ($this->app['config']['images.default'] ?? null);

        if (!is_null($name)) {
            $key = "image-bridge:{$name}";

            if (isset($this->app[$key])) {
                $results = $this->app[$key];
            }
        }

        return $results;
    }
}
