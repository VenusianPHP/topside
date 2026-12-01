<?php

namespace Surface\Graphics;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class GraphicsServiceProvider extends ServiceProvider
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
        $this->app->registerSingleton('graphics.recorders', fn (FrameworkCore $app) => new RecorderManager($app));
        $this->app->alias('graphics.recorders', RecorderManager::class);
    }
}
