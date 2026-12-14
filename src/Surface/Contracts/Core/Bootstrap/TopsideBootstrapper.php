<?php

namespace Surface\Contracts\Core\Bootstrap;

use Voyager\Contracts\Core\FrameworkCore as Application;

interface TopsideBootstrapper
{
    public function bootstrap(Application $app): void;
}
