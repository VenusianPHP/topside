<?php

namespace Surface\Painting;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class PaintingServiceProvider extends ServiceProvider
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
        $this->app->registerSingleton(
            PaintingBridgeRepository::class,
            fn(FrameworkCore $app) => new PaintingBridgeRepository($app),
        );
    }
}
