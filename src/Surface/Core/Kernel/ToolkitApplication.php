<?php

namespace Surface\Core\Kernel;

use ReflectionException;
use Surface\Toolkits\Presentation;
use Voyager\Core\ApplicationKernel;
use Surface\Core\Actions\Bootstrap\LoadSignals;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use Surface\Core\Actions\Bootstrap\LoadDeathWatcher;

class ToolkitApplication extends TargetOutputApplication
{
    protected array $surface_bootstrappers = [
        LoadDeathWatcher::class,
        LoadSignals::class
    ];

    protected function released(): void {
        $this->releaseVisualOutputs();
    }

    /**
     * @throws ReflectionException
     */
    protected function activate(): void
    {
        $this->app->make(ApplicationShell::class)->open();
        Presentation::driver()->navigator()->go('/');
        Presentation::driver()->present();
    }

    protected function releaseVisualOutputs(): void
    {
        if ($this->app->isResolved('toolkit-adapters')) {

        }
    }
}