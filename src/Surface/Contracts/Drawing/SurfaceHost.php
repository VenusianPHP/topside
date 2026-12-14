<?php

namespace Surface\Contracts\Drawing;

/**
 * Something that shows a drawing surface: a window stage, a toolkit canvas, a framebuffer device or an
 * IC panel. A surface is queued before the host comes up, because a host can fix at creation what
 * depends on what will draw, and the host attaches it when it does.
 *
 * A refusal is logged and leaves things as they were.
 */
interface SurfaceHost
{
    /**
     * Claims the surface for the next time the host comes up. A surface queued before it is released.
     */
    public function queueSurface(DrawingSurface $surface): static;

    /**
     * Releases the queued surface.
     */
    public function unqueueSurface(): static;

    /**
     * The surface queued on this host or attached to it.
     */
    public function drawingSurface(): ?DrawingSurface;
}
