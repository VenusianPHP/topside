<?php

namespace Surface\Toolkits;

use ReflectionException;
use Surface\Toolkits\Views\Sharp;
use Surface\Core\Shells\ToolkitShell;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class ToolkitsServiceProvider extends ServiceProvider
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
            ToolkitBridgeRepository::class,
            fn(FrameworkCore $app) => new ToolkitBridgeRepository($app),
        );

        $this->app->registerSingleton(
            Sharp::class,
            function (FrameworkCore $app): Sharp {
                $resources = $app['config']['ui-toolkits.sharp.resources'] ?? $app->basePath('resources');
                $cache = $app['config']['ui-toolkits.sharp.cache'] ?? $app->basePath('storage/cache/sharp');
                $components = $app['config']['ui-toolkits.sharp.components'] ?? ['components', 'layouts'];

                return new Sharp($resources, $cache, componentFolders: $components);
            },
        );

        $this->app->registerSingleton(Navigator::class, fn(FrameworkCore $app) => new Navigator($app));
        View::serve($this->app);

        $this->app->registerSingleton(ToolkitShell::class, fn(FrameworkCore $app) => new ToolkitShell($app));
    }
}
