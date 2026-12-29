<?php

namespace Surface\Painting;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;
use Surface\Painting\Shading\ShaderCompiling;
use Surface\Painting\Shading\ShaderSetRepository;
use Surface\Painting\Shading\ShaderCompilerManager;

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
        Painting::make($this->app);

        $this->app->registerSingleton(
            PaintingBridgeRepository::class,
            fn(FrameworkCore $app) => new PaintingBridgeRepository($app),
        );

        ShaderCompiling::make($this->app);

        $this->app->registerSingleton(
            ShaderSetRepository::class,
            fn() => new ShaderSetRepository(),
        );

        $this->app->registerSingleton(
            ShaderCompilerManager::class,
            fn(FrameworkCore $app) => new ShaderCompilerManager($app),
        );

        $this->app->registerSingleton(
            PaintingDrawerRepository::class,
            fn() => new PaintingDrawerRepository(),
        );

        $this->registerDrawerProviders();
    }

    /**
     * Registers the provider config.painting.drawers names for each drawer, so the one entry puts
     * the drawer on every side a painter may run on: here, and on a painting thread or worker
     * process, which registers this provider as it boots.
     */
    protected function registerDrawerProviders(): void
    {
        $named = $this->app->has('config') ? ($this->app['config']['painting.drawers'] ?? []) : [];

        foreach (is_array($named) ? $named : [] as $provider) {
            if (is_string($provider) && class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }
}
