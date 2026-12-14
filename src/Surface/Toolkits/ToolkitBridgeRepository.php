<?php

namespace Surface\Toolkits;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Toolkits\ToolkitBridge;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class ToolkitBridgeRepository
{
    public function __construct(
        protected FrameworkCore $app,
    ) {}

    public function bridge(?string $name = null): ?ToolkitBridge
    {
        $results = null;

        $name ??= ($this->app['config']['ui-toolkits.default'] ?? null);

        if (!is_null($name)) {
            $key = "toolkit-bridge:{$name}";

            if (isset($this->app[$key])) {
                $results = $this->app[$key];
            }
        }

        return $results;
    }

    public function forWindow(MixedFunctionWindow $window): ?ToolkitBridge
    {
        return $this->bridge($window->toolkit());
    }
}
