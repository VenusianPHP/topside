<?php

namespace Surface\Core\Providers;

use Voyager\Filesystem\Filesystem;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Console\SharpCacheCommand;
use Surface\Core\Console\ControllerMakeCommand;
use Surface\Core\Console\MiddlewareMakeCommand;
use Surface\Fonts\FontsServiceProvider;
use Surface\Input\InputServiceProvider;
use Surface\Images\ImagesServiceProvider;
use Surface\Painting\PaintingServiceProvider;
use Surface\Toolkits\ToolkitsServiceProvider;
use Surface\Windowing\WindowingServiceProvider;
use Voyager\NutsAndBolts\AggregateServiceProvider;

class TopsideServiceProvider extends AggregateServiceProvider
{
    protected array $configs = [
        'fonts' => 'fonts',
        'images' => 'images',
        'input' => 'input',
        'painting' => 'painting',
        'windowing' => 'windowing',
        'ui-toolkits' => 'ui-toolkits',
        'window-stages' => 'window-stages',
        'main.presentation' => 'presentation',
    ];

    protected array $providers = [
        FontsServiceProvider::class,
        ImagesServiceProvider::class,
        InputServiceProvider::class,
        PaintingServiceProvider::class,
        ToolkitsServiceProvider::class,
        WindowingServiceProvider::class,
    ];

    public function register(): void
    {
        $this->mergeConfigs();

        parent::register();

        // The staged shell is one for the application, as the toolkit shell is.
        $this->app->registerSingleton(ActorStageShell::class, fn (FrameworkCore $app) => new ActorStageShell($app));

        // The console loads a command only when the container has it bound, so each is bound here.
        $this->app->registerSingleton(SharpCacheCommand::class);
        $this->app->registerSingleton(ControllerMakeCommand::class, fn () => new ControllerMakeCommand(new Filesystem));
        $this->app->registerSingleton(MiddlewareMakeCommand::class, fn () => new MiddlewareMakeCommand(new Filesystem));
    }

    public function boot(): void
    {
        $this->publishConfigs();
        $this->commands([
            ControllerMakeCommand::class,
            MiddlewareMakeCommand::class,
            SharpCacheCommand::class,
        ]);
    }

    protected function configs(): array
    {
        $dir = dirname(__DIR__, 4).'/config';

        return array_map(fn($path) => "{$dir}/{$path}.php", $this->configs);
    }

    protected function mergeConfigs(): void
    {
        foreach ($this->configs() as $key => $path) {
            $this->mergeConfigFrom($path, $key);
        }
    }

    protected function publishConfigs(): void
    {
        $published = [];
        foreach ($this->configs() as $key => $path) {
            $published[$path] = $this->app->configPath("{$key}.php");
        }

        $this->publishes($published, 'surface-config');
    }
}
