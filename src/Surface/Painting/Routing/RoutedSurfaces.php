<?php

namespace Surface\Painting\Routing;

use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Painting\Shading\PaintsSurface;

/**
 * The surfaces a worker's painters are prepared on, by painter name, where the painters run.
 */
final class RoutedSurfaces
{
    /** @var array<string, RoutedSurfaceHost> */
    private array $hosts = [];

    public function __construct(
        private readonly PaintingBridge $bridge,
    ) {}

    /**
     * Prepares the painter on a surface that has the caller's geometry, handle and API name. A
     * painter prepared on one before keeps the same surface, reshaped, unless the API name differs.
     *
     * @return bool false for a painter that does not paint on a surface, and when it refused
     */
    public function prepare(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api): bool
    {
        $painter = $this->bridge->painter($name);

        if (!($painter instanceof PaintsSurface)) {
            return false;
        }

        $host = $this->hosts[$name] ?? null;

        if (is_null($host) || ($host->api !== $api)) {
            $host = $this->hosts[$name] = new RoutedSurfaceHost($this->bridge, $api);
        }

        return $host->place($geometry, $handle) && $painter->prepareOn($host->drawingSurface());
    }

    public function forget(string $name): void
    {
        unset($this->hosts[$name]);
    }
}
