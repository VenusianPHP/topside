<?php

namespace Surface\Contracts\Painting\Shading;

use Surface\Contracts\Drawing\DrawingSurface;

/**
 * Implemented by painters that draw on a surface's native handle and show each frame themselves.
 */
interface PaintsSurface
{
    /**
     * Makes the target on the surface's handle, at the surface's geometry. From then on begin()
     * compares the surface's generation and remakes the target when it differs, and end() shows
     * the frame.
     *
     * @return bool false, with the reason logged, for a surface that is not attached, one whose host
     *              shows pixels it is handed, and a handle or API the painter has no path for
     */
    public function prepareOn(DrawingSurface $surface): bool;

    /**
     * The surface the painter is prepared on, or null when it is unprepared or paints offscreen.
     */
    public function surface(): ?DrawingSurface;
}
