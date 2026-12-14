<?php

namespace Surface\Painting;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Painting\PaintingBridge;

class PaintingBridgeRepository
{
    public function __construct(
        protected FrameworkCore $app,
    ) {}

    public function bridge(?string $name = null): ?PaintingBridge
    {
        $results = null;

        $name ??= ($this->app['config']['painting.default'] ?? null);

        if (!is_null($name)) {
            $key = "painting-bridge:{$name}";

            if (isset($this->app[$key])) {
                $results = $this->app[$key];
            }
        }

        return $results;
    }
}
