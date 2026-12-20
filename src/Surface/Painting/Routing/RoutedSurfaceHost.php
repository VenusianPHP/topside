<?php

namespace Surface\Painting\Routing;

use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceHost;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Painting\PaintingLibraryConnectionBridge;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;

/**
 * Where a painter runs, the stand-in for the host of the surface it was asked to paint on. The real
 * host stays with the caller; what crosses is the surface's geometry, its native handle and its API
 * name, and this host attaches a shader surface of its own with them. It shows nothing itself: a
 * painter on a handle shows its own frames.
 */
final class RoutedSurfaceHost implements SurfaceHost
{
    private ShaderSurface $surface;

    public function __construct(
        private readonly PaintingBridge $bridge,
        public readonly ?string $api = null,
    ) {
        $this->surface = new ShaderSurface($api);
        $this->surface->claim($this);
    }

    /**
     * Attaches the surface with what the caller's host gave, or reshapes it when it is attached
     * already, which raises its generation when either differs.
     */
    public function place(SurfaceGeometry $geometry, NativeHandle $handle): bool
    {
        $backing = new SurfaceBacking($handle);

        return ($this->surface->status() == AttachmentStatus::ATTACHED)
            ? $this->surface->reshape($this, $geometry, $backing)
            : $this->surface->attach($this, $geometry, $backing);
    }

    /**
     * The surface is this host's own from the start, so there is nothing to queue.
     */
    public function queueSurface(DrawingSurface $surface): static
    {
        return $this;
    }

    /**
     * The surface stays with this host for as long as the painter is prepared on it.
     */
    public function unqueueSurface(): static
    {
        return $this;
    }

    public function drawingSurface(): ?DrawingSurface
    {
        return $this->surface;
    }

    /**
     * A shader surface is handed no pixels.
     */
    public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool
    {
        return false;
    }

    public function logFailure(string $message, array $context = []): void
    {
        if ($this->bridge instanceof PaintingLibraryConnectionBridge) {
            $this->bridge->logFailure($message, $context);
        }
    }
}
