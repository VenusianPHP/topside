<?php

namespace Surface\Displays;

use Voyager\IOPools\Resources\WakeSource;

/**
 * Keeps the event loop running while a display is open. A display has nothing to say to the loop, and
 * a loop with no work ends, so an application waiting for input or a timer would end with it.
 */
class DisplayKeeper extends WakeSource
{
    public function wakes(): array
    {
        return [];
    }

    public function woke(array $fired): void {}
}
