<?php

namespace Surface\NutsAndBolts;

use Voyager\Contracts\Core\FrameworkCore;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;

abstract class TopsideApplicationShell implements ApplicationShell
{
    public function __construct(
        protected FrameworkCore $app
    ) {}
}