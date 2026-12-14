<?php

namespace Surface\Core\Bootstrap;

use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\Core\FrameworkCore as Application;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;

class LoadNavigationService implements TopsideBootstrapper
{
    public function bootstrap(Application $app): void
    {
        // The application's routes are declared before anything can navigate to one.
        $routes = $app->basePath('routes/navigation.php');

        if (is_file($routes)) {
            require $routes;
        }

        // One Navigator for the application: each window is attached to it as it opens.
        $app->make(Navigator::class);
    }
}
