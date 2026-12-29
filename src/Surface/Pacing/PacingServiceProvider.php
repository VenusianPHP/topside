<?php

namespace Surface\Pacing;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class PacingServiceProvider extends ServiceProvider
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
        Pacing::make($this->app);

        $this->app->registerSingleton(
            FrameSourceManager::class,
            fn(FrameworkCore $app) => new FrameSourceManager($app),
        );
    }
}
