<?php

namespace Surface\Core\Shells;

use Surface\Displays\Display;
use Surface\Displays\WiredPanel;
use Surface\Contracts\Displays\DisplayException;
use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DisplayPanel;

/**
 * The shell of an application shown on a panel wired to a bus of this machine, conjured from
 * ScrapyardIO's circuit catalog.
 */
class WiredPanelShell extends DisplayShell
{
    protected function makeDisplay(): Display
    {
        $config = $this->app['config']['displays.panel'] ?? [];
        $circuit = $config['circuit'] ?? null;

        if(is_null($circuit) || ($circuit === ''))
        {
            throw new DisplayException('No panel is named: set displays.panel.circuit.');
        }

        if(!$this->app->has('circuit'))
        {
            throw new DisplayException('ScrapyardIO is not installed, so there is no circuit catalog to find a panel in.');
        }

        try
        {
            $panel = $this->app['circuit']->conjure($circuit, $config['config'] ?? null);
        }
        catch(GPIOLevelException $refusal)
        {
            throw new DisplayException("Panel [{$circuit}] could not be made: {$refusal->getMessage()}", previous: $refusal);
        }

        if(!($panel instanceof DisplayPanel))
        {
            throw new DisplayException("Circuit [{$circuit}] is not a display panel.");
        }

        return new WiredPanel($this->app, $panel, $circuit, (float) ($config['scale'] ?? 1.0));
    }
}
