<?php

namespace Surface\Core\Shells;

use Surface\Displays\Display;
use Surface\Displays\MappedDisplay;
use Surface\Contracts\Displays\DisplayException;

/**
 * The shell of an application drawn into a display's own memory, opened by a ScrapyardIO memory driver.
 */
class MappedDisplayShell extends DisplayShell
{
    protected function makeDisplay(): Display
    {
        $config = $this->app['config']['displays.mapped'] ?? [];
        $device = $config['device'] ?? null;

        if(is_null($device) || ($device === ''))
        {
            throw new DisplayException('No display is named: set displays.mapped.device.');
        }

        if(!$this->app->has('gpio.memory'))
        {
            throw new DisplayException('No memory drivers are installed to open a display with: install a ScrapyardIO adapter that has them.');
        }

        return new MappedDisplay(
            $this->app,
            $this->app['gpio.memory']->driver($config['driver'] ?? null),
            $device,
            (float) ($config['scale'] ?? 1.0),
        );
    }
}
