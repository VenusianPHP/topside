<?php

namespace Surface\Media;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class MediaServiceProvider extends ServiceProvider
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
        Media::make($this->app);

        $this->app->registerSingleton(
            MediaPlayerManager::class,
            fn(FrameworkCore $app) => new MediaPlayerManager($app),
        );

        $this->app->registerSingleton(
            SoundEngineManager::class,
            fn(FrameworkCore $app) => new SoundEngineManager($app),
        );

        $this->app->registerSingleton(
            MediaDecoderManager::class,
            fn(FrameworkCore $app) => new MediaDecoderManager($app),
        );

        $this->app->registerSingleton(
            SoundOutputManager::class,
            fn(FrameworkCore $app) => new SoundOutputManager($app),
        );
    }
}
