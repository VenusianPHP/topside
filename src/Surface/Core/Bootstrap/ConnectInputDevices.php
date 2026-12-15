<?php

namespace Surface\Core\Bootstrap;

use Surface\Input\Input;
use Surface\Core\Shells\WindowedShell;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use Voyager\Contracts\Core\FrameworkCore as Application;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;

class ConnectInputDevices implements TopsideBootstrapper
{
    public function bootstrap(Application $app): void
    {
        // The output's library is online by now, so a driver that reads game controllers through it
        // can start them. Keys and the pointer are watched once the shell's window is up.
        $shell = $app->make(ApplicationShell::class);

        Input::open($shell instanceof WindowedShell ? $shell->library() : null);
    }
}
