<?php

namespace Surface\Core\Bootstrap;

use Surface\Fonts\Text;
use Surface\Fonts\FontRepository;
use Voyager\Contracts\Core\FrameworkCore as Application;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;

class LoadFonts implements TopsideBootstrapper
{
    public function bootstrap(Application $app): void
    {
        // Every font the application lists is found on disk before the first window opens, so
        // nothing that draws text has to look for a file.
        $app->make(FontRepository::class)->load();

        // Then each is opened in the library that sets the text, so a font it refuses is known now.
        Text::open();
    }
}
