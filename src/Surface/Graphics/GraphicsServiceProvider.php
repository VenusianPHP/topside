<?php

namespace Surface\Graphics;

use ReflectionException;
use Surface\Contracts\NutsAndBolts\PathMaker;
use Surface\Graphics\Drivers\C\CPathMaker;
use Surface\Graphics\Drivers\PHP\PHPPathMaker;
use Surface\Graphics\Recorders\CDrawListRecorder;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class GraphicsServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->registerSingletons();
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        $this->app->registerSingleton('graphics.recorders', fn (FrameworkCore $app) => new RecorderManager($app));
        $this->app->alias('graphics.recorders', RecorderManager::class);

        // A path for no recording, kept as the recorder graphics.recorder gives keeps its paths.
        $this->app->registerSingleton(PathMaker::class, fn (FrameworkCore $app) => $app->make('graphics.recorders')->driver() instanceof CDrawListRecorder
            ? new CPathMaker()
            : new PHPPathMaker());
    }
}
