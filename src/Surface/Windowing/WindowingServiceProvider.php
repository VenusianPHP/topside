<?php

namespace Surface\Windowing;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class WindowingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerSingletons();
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        WindowingEngine::make($this->app);
        $this->app->registerSingleton(WindowBridgeRepository::class, fn(FrameworkCore $app) => new WindowBridgeRepository($app));
    }
}