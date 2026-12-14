<?php

namespace Surface\Core\Bootstrap;

use Surface\Images\Images;
use Surface\Painting\Painting;
use Voyager\Contracts\Core\FrameworkCore as Application;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;

class ConnectPaintingLibraries implements TopsideBootstrapper
{
    public function bootstrap(Application $app): void
    {
        // The router is readied on the application's loop and the image library brought online
        // before the first window opens, so a library no package registered is known now.
        Painting::open();
        Images::open();
    }
}
