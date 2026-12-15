<?php

namespace Surface\Media;

use Closure;
use Voyager\IOPools\Resources\Pollable;

/**
 * Turns every open player and the sound engine once each turn of the loop. It keeps the loop running,
 * so a source that is playing is heard to its end.
 */
class MediaPoller extends Pollable
{
    /**
     * @param Closure(): void $turn
     */
    public function __construct(
        protected Closure $turn,
    ) {}

    public function tick(): void
    {
        ($this->turn)();
    }
}
