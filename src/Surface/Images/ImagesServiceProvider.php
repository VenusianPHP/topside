<?php

namespace Surface\Images;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class ImagesServiceProvider extends ServiceProvider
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
        Images::make($this->app);

        $this->app->registerSingleton(
            ImageBridgeRepository::class,
            fn(FrameworkCore $app) => new ImageBridgeRepository($app),
        );
    }
}
