<?php

namespace Surface\Windows\EventLoop;

use Surface\Contracts\Windows\Stager;
use Voyager\IOPools\Resources\Pollable;

/**
 * The loop resource for a stager: ticked at the loop's pace, it hands the stager's library its turn to deliver the
 * events of its windows, without waiting. Never crowned: the loop sleeps in its own waiter, so an application's timers
 * and the windows' events share one loop.
 */
class StagerPoller extends Pollable
{
    public function __construct(
        protected readonly Stager $stager
    ) {}

    public function tick(): void
    {
        $this->stager->pump();
    }
}
