<?php

namespace Surface\Gpu;

use ReflectionException;
use Voyager\NutsAndBolts\ServiceProvider;
use Voyager\Contracts\Core\FrameworkCore;

class GpuServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->app->registerSingleton('gpu', fn (FrameworkCore $app) => new GpuManager($app));
        $this->app->alias('gpu', GpuManager::class);
    }
}
