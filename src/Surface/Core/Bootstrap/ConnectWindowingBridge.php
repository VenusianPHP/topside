<?php

namespace Surface\Core\Bootstrap;

use Surface\Core\Shells\WindowedShell;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use Voyager\Contracts\Core\FrameworkCore as Application;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;

class ConnectWindowingBridge implements TopsideBootstrapper
{
    public function bootstrap(Application $app): void
    {
        $shell = $app->make(ApplicationShell::class);

        if(!($shell instanceof WindowedShell))
        {
            $class_name = WindowedShell::class;
            throw new ToolkitException("A windowed application can only run inside a {$class_name}.");
        }
    }
}