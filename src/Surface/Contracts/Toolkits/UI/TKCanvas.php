<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\Contracts\Drawing\SurfaceHost;

/**
 * A widget that hosts a drawing surface, as a staged window does for its whole content.
 *
 * A canvas takes its surface when it is built, because a toolkit can fix at creation what depends on
 * what will draw. It attaches the surface on the first turn its widget is in a window, keeps the
 * surface's geometry and backing in line with the widget every turn, and lets the surface go when it
 * is removed. A view that hands it another surface gets a new canvas.
 */
interface TKCanvas extends TKPrimitive, SurfaceHost
{
    /**
     * Whether the canvas has its surface attached and the surface can be drawn on.
     */
    public function drawable(): bool;

    /**
     * Brings the surface in line with the widget: attaches it once the widget is in a window, and
     * reshapes it when the widget's size or scale has changed. The window's Kit calls it every turn.
     */
    public function refresh(): void;
}
