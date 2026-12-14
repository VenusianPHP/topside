<?php

namespace Surface\Windowing;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Windowing\WindowBridge;

class WindowBridgeRepository
{
    public function __construct(
        protected FrameworkCore $app
    ) {}

    public function bridge(?string $name = null): ?WindowBridge
    {
        $results = null;

        $name ??= ($this->app['config']['windowing.default'] ?? null);

        if(!is_null($name))
        {
            $key = "window-bridge:{$name}";
            if(isset($this->app[$key]))
            {
                $results = $this->app[$key];
            }
        }

        return $results;
    }
}