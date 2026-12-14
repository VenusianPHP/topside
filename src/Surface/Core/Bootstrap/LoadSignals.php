<?php

namespace Surface\Core\Bootstrap;

use ReflectionException;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;
use Voyager\Contracts\Vessel\TheServiceContainer as Application;

class LoadSignals implements TopsideBootstrapper
{
    /**
     * @throws ReflectionException
     */
    public function bootstrap(Application $app): void
    {
        // The primary window closing ends the application, unless config.ui-toolkits.window.quit_on_close
        // is off. Quit is posted as mail, so the app's own WindowClosed listeners run before the loop stops.
        $app['signals']->listen(WindowClosed::class, function (WindowClosed $closed) use ($app): void {
            if ($closed->window === 'main' && ($app['config']['ui-toolkits.window.quit_on_close'] ?? true)) {
                $app['signals']->dispatch(new QuitRequested($closed->window));
            }
        });

        // Signals are dispatched under each interface they implement, so this is every
        // primitive's mail: the handler of the view on screen in that window runs.
        $app['signals']->listen(PrimitiveMail::class, function (PrimitiveMail $mail) use ($app): void {
            $app->make(Navigator::class)->mountedView($mail->window())?->dispatch($mail);
        });
    }
}
