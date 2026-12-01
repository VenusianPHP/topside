<?php

namespace Surface\Engines;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class DrawingEnginesServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->registerSingletons();
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        $this->app->registerSingleton('engines', fn (FrameworkCore $app) => new EngineManager($app));
        $this->app->alias('engines', EngineManager::class);

        $this->app->registerSingleton('engines.kernel', fn (FrameworkCore $app) => new DrawingKernel($app));
        $this->app->alias('engines.kernel', DrawingKernel::class);
    }
}