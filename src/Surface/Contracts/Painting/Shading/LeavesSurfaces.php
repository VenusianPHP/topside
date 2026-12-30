<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A painter that can leave the surface it is prepared on and keep the rest: its compiled programs,
 * its meshes and textures, and its own targets belong to its library's device, not to a window.
 */
interface LeavesSurfaces
{
    /**
     * Frees the frame target and whatever else was made on the surface's native handle, and leaves
     * the painter unprepared. It can be prepared again, on any surface or in memory.
     *
     * @return bool false when the painter is on no surface, and while it is painting a frame
     */
    public function leaveSurface(): bool;
}
