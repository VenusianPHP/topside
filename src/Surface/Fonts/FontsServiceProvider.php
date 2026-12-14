<?php

namespace Surface\Fonts;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class FontsServiceProvider extends ServiceProvider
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
        Fonts::make($this->app);
        FontLoading::make($this->app);
        Text::make($this->app);

        $this->app->registerSingleton(
            FontLoadingManager::class,
            fn(FrameworkCore $app) => new FontLoadingManager($app),
        );

        $this->app->registerSingleton(
            TextSettingManager::class,
            fn(FrameworkCore $app) => new TextSettingManager($app),
        );

        $this->app->registerSingleton(
            FontFinderManager::class,
            fn(FrameworkCore $app) => new FontFinderManager($app),
        );

        $this->app->registerSingleton(
            FontRepository::class,
            function (FrameworkCore $app) {
                // An application that lists no folder keeps its fonts in its storage folder.
                $paths = $app['config']['fonts.paths'] ?? [];

                return new FontRepository(
                    $app,
                    new FontFileFinder($paths === [] ? [$app->storagePath('fonts')] : $paths),
                    $app->make(FontFinderManager::class),
                );
            },
        );
    }
}
