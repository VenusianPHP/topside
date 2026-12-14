<?php

namespace Surface\Painting\Routing;

use Voyager\IOPools\WorkerPools\Thread\ThreadSupport;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingBridge;

/**
 * Chooses the best painting route once when a routed painter is created:
 * 1. THREAD  (ext-parallel + ThreadSupport::probe() + bridge->leavesMainThread())
 * 2. PROCESS (ext-posi shm_open + mmap)
 * 3. INLINE  (calling process)
 */
class PaintingRouteSelector
{
    public static function select(PaintingBridge $bridge, ?PaintingRoute $force = null): PaintingRoute
    {
        if (!is_null($force)) {
            return $force;
        }

        if (
            extension_loaded('parallel')
            && $bridge->leavesMainThread()
            && ThreadSupport::probe()->supported
        ) {
            return PaintingRoute::THREAD;
        }

        if (function_exists('shm_open') && function_exists('mmap')) {
            return PaintingRoute::PROCESS;
        }

        return PaintingRoute::INLINE;
    }
}
