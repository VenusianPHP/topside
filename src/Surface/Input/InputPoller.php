<?php

namespace Surface\Input;

use Voyager\IOPools\Resources\Pollable;

/**
 * Reads the game controllers once each turn of the loop, for a driver whose library is polled.
 */
class InputPoller extends Pollable
{
    public function __construct(
        protected Gamepads $gamepads,
    ) {}

    public function tick(): void
    {
        $this->gamepads->read();
    }
}
