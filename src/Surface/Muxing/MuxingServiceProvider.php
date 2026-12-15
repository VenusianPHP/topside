<?php

namespace Surface\Muxing;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class MuxingServiceProvider extends ServiceProvider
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
        Muxing::make($this->app);

        $this->app->registerSingleton(
            PixelMuxerManager::class,
            fn(FrameworkCore $app) => new PixelMuxerManager($app),
        );

        $this->app->registerSingleton(
            PixelMuxingRouter::class,
            fn(FrameworkCore $app) => new PixelMuxingRouter($app, $app->get(PixelMuxerManager::class)),
        );
    }
}
