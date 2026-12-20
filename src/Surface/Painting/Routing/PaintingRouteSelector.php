<?php

namespace Surface\Painting\Routing;

use Voyager\IOPools\WorkerPools\Thread\ThreadSupport;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingBridge;

/**
 * Chooses the best painting route once when a routed painter is created:
 * 1. THREAD  (ext-parallel + ThreadSupport::probe() + bridge->leavesMainThread())
 * 2. PROCESS (ext-posi shm_open + mmap + bridge->leavesProcess())
 * 3. INLINE  (calling process)
 *
 * A bridge whose painters may not leave the process is never given PROCESS, asked for or not: it is
 * given the best route that stays.
 */
class PaintingRouteSelector
{
    public static function select(PaintingBridge $bridge, ?PaintingRoute $force = null): PaintingRoute
    {
        $leaves = $bridge->leavesProcess();

        if (!is_null($force) && ($leaves || $force !== PaintingRoute::PROCESS)) {
            return $force;
        }

        if (
            extension_loaded('parallel')
            && $bridge->leavesMainThread()
            && ThreadSupport::probe()->supported
        ) {
            return PaintingRoute::THREAD;
        }

        if ($leaves && function_exists('shm_open') && function_exists('mmap')) {
            return PaintingRoute::PROCESS;
        }

        return PaintingRoute::INLINE;
    }
}
