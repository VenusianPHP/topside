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
    }
}
