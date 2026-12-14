<?php

namespace Surface\Core\Bootstrap;

use ReflectionException;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;
use Voyager\Contracts\Vessel\TheServiceContainer as Application;

class LoadStageSignals implements TopsideBootstrapper
{
    /**
     * @throws ReflectionException
     */
    public function bootstrap(Application $app): void
    {
        // The staged window closing ends the application, unless config.window-stages.window.quit_on_close
        // is off. Quit is dispatched as a signal, so the app's own WindowClosed listeners run before the
        // loop stops.
        $app['signals']->listen(WindowClosed::class, function (WindowClosed $closed) use ($app): void {
            if ($closed->window === 'main' && ($app['config']['window-stages.window.quit_on_close'] ?? true)) {
                $app['signals']->dispatch(new QuitRequested($closed->window));
            }
        });
    }
}
