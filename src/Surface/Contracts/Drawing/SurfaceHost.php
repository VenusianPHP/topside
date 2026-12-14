<?php

namespace Surface\Contracts\Drawing;

use Surface\Contracts\Drawing\Commands\Rect;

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

    /**
     * Shows pixels on the host, for the surface attached to it. The pixels have the surface's size and
     * the format the host states in its geometry. They are the memory the host lent, painted in place,
     * or any other memory, which the host takes in through its library first. The host has stopped
     * reading them when this returns.
     *
     * @param Rect ...$changed the rectangles, in pixels, that changed since the last pixels shown; none is all of them
     * @return bool false when nothing was shown
     */
    public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool;

    /**
     * Logs why the host, or the surface it hosts, refused what was asked of it.
     *
     * @param array<string, mixed> $context
     */
    public function logFailure(string $message, array $context = []): void;
}
