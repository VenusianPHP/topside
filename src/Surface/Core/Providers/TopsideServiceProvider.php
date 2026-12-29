<?php

namespace Surface\Core\Providers;

use Voyager\Filesystem\Filesystem;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Core\Shells\ToolkitShell;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Shells\WiredPanelShell;
use Surface\Core\Shells\MappedDisplayShell;
use Surface\Core\Console\SharpCacheCommand;
use Surface\Core\Console\TopsideInstallCommand;
use Surface\Core\Console\ControllerMakeCommand;
use Surface\Core\Console\MiddlewareMakeCommand;
use Surface\Fonts\FontsServiceProvider;
use Surface\Input\InputServiceProvider;
use Surface\Images\ImagesServiceProvider;
use Surface\Media\MediaServiceProvider;
use Surface\Muxing\MuxingServiceProvider;
use Surface\Pacing\PacingServiceProvider;
use Surface\Painting\PaintingServiceProvider;
use Surface\Toolkits\ToolkitsServiceProvider;
use Surface\Windowing\WindowingServiceProvider;
use Voyager\NutsAndBolts\AggregateServiceProvider;

class TopsideServiceProvider extends AggregateServiceProvider
{
    protected array $configs = [
        'displays' => 'displays',
        'fonts' => 'fonts',
        'images' => 'images',
        'input' => 'input',
        'media' => 'media',
        'muxing' => 'muxing',
        'pacing' => 'pacing',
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
        MediaServiceProvider::class,
        MuxingServiceProvider::class,
        PacingServiceProvider::class,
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
        $this->app->registerSingleton(ToolkitShell::class, fn (FrameworkCore $app) => new ToolkitShell($app));

        $this->app->registerSingleton(MappedDisplayShell::class, fn (FrameworkCore $app) => new MappedDisplayShell($app));
        $this->app->registerSingleton(WiredPanelShell::class, fn (FrameworkCore $app) => new WiredPanelShell($app));

        // The console loads a command only when the container has it bound, so each is bound here.
        $this->app->registerSingleton(SharpCacheCommand::class);
        $this->app->registerSingleton(ControllerMakeCommand::class, fn () => new ControllerMakeCommand(new Filesystem));
        $this->app->registerSingleton(MiddlewareMakeCommand::class, fn () => new MiddlewareMakeCommand(new Filesystem));
        $this->app->registerSingleton(TopsideInstallCommand::class, fn () => new TopsideInstallCommand(new Filesystem));
    }

    public function boot(): void
    {
        $this->publishConfigs();
        $this->commands([
            ControllerMakeCommand::class,
            MiddlewareMakeCommand::class,
            SharpCacheCommand::class,
            TopsideInstallCommand::class,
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
