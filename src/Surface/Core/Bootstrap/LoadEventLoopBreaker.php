<?php

namespace Surface\Core\Bootstrap;

use Voyager\Contracts\Signals\SignalDispatcher;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Voyager\Contracts\Core\FrameworkCore as Application;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;

class LoadEventLoopBreaker implements TopsideBootstrapper
{
    public function bootstrap(Application $app): void
    {
        /**
         * @var LoopInterface $loop
         * @var SignalDispatcher $signals
         */
        [$loop, $signals] = [$app['event-loop'], $app['signals']];

        $signals->listen(QuitRequested::class, fn () => $loop->stop(0));
    }
}
