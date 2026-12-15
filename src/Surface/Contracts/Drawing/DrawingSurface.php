<?php

namespace Surface\Contracts\Drawing;

use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;

/**
 * A rectangle of pixels that does not know where it will be shown. A host claims it, then attaches it
 * with the geometry and backing it has, and reshapes it as they change.
 *
 * The first seven calls are for whoever draws. The last five are for the host: each takes the host, and
 * answers false to any host but the one that claimed the surface.
 */
interface DrawingSurface
{
    public function status(): AttachmentStatus;

    /**
     * The host the surface is queued on or attached to.
     */
    public function host(): ?SurfaceHost;

    /**
     * The geometry the host gave, or null while detached.
     */
    public function geometry(): ?SurfaceGeometry;

    /**
     * The backing the host gave, or null while detached.
     */
    public function backing(): ?SurfaceBacking;

    /**
     * Whether the surface is attached and wider and taller than 0 pixels.
     */
    public function drawable(): bool;

    /**
     * A count that goes up each time the geometry or backing changes, and at each attach and detach. A
     * drawer keeps the number it last saw and compares, to learn of a resize or a loss.
     */
    public function generation(): int;

    /**
     * Puts what the painter last painted on the surface's target: the painter's memory and the
     * rectangles it repainted are handed to the host, converted first when the host shows another
     * format. The painter is one prepared for the surface's size.
     *
     * @return bool false when nothing was shown; why is logged through the host
     */
    public function present(PaintsMemory $painter): bool;

    /**
     * Queues the surface on a host.
     *
     * @return bool false when another host has it
     */
    public function claim(SurfaceHost $host): bool;

    /**
     * Unqueues the surface from its host.
     *
     * @return bool false while it is attached
     */
    public function release(SurfaceHost $host): bool;

    /**
     * Attaches the surface with what its host has to show it through.
     */
    public function attach(SurfaceHost $host, SurfaceGeometry $geometry, SurfaceBacking $backing): bool;

    /**
     * Replaces the geometry and backing of an attached surface when either differs.
     */
    public function reshape(SurfaceHost $host, SurfaceGeometry $geometry, SurfaceBacking $backing): bool;

    /**
     * Takes the surface back to detached, still claimed by its host.
     */
    public function detach(SurfaceHost $host): bool;
}
