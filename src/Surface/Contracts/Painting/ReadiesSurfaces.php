<?php

namespace Surface\Contracts\Painting;

use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceGeometry;

/**
 * What a painting library does to a window before a painter draws on it, on the thread that owns the
 * window. A painter may run on a thread of its own; what it draws on is made and joined to the
 * window here, where a window system wants that done, and the painter is handed the result.
 *
 * Both calls are window-system calls that return at once. Neither waits for the painting side.
 */
interface ReadiesSurfaces
{
    /**
     * Makes what a painter draws on, joins it to the window behind the handle, and answers the handle
     * the painter is to be given. A library with nothing to make answers the handle it was handed.
     * Asked again for a window it already readied, it answers the same and brings it to the geometry.
     */
    public function readySurface(NativeHandle $handle, SurfaceGeometry $geometry): NativeHandle;

    /**
     * Takes out of the window what readySurface() made for the handle it answered.
     */
    public function leaveSurface(NativeHandle $readied): void;
}
