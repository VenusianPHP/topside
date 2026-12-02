<?php

namespace Surface\Windows;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\Contracts\IOPools\Loop;
use Voyager\NutsAndBolts\ServiceProvider;

class WindowsServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->app->registerSingleton('windows', fn (FrameworkCore $app) => new WindowManager($app));
        $this->app->alias('windows', WindowManager::class);

        $this->provisionEventLoop();
    }

    /** Stagers made before the event loop join it when it is made, while the application runs. */
    protected function provisionEventLoop(): void
    {
        $this->callAfterResolving('event-loop', function (Loop $loop): void {
            if ($this->app->isApplicationRunning() && $this->app->isResolved('windows')) {
                $this->app->make('windows')->joinLoop($loop);
            }
        });
    }
}
