<?php

namespace Surface\Windowing;

use Voyager\IOPools\Resources\Pollable;

/**
 * A loop resource for a windowing library that is polled. The loop waits in its own waiter and the
 * library handles what it has waiting once a turn.
 */
class LibraryPoller extends Pollable
{
    public function __construct(
        protected WindowingLibraryConnectionBridge $bridge,
    ) {}

    public function tick(): void
    {
        $this->bridge->commit();
    }
}
