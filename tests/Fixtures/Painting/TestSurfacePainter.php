<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\Shading\PaintsSurface;

/**
 * A test painter that can be prepared on a surface. It calls no graphics API: it keeps what each
 * surface it was prepared on gave it, and makes its usual pretend target of the surface's size.
 */
class TestSurfacePainter extends TestPainter implements PaintsSurface
{
    /** @var list<array{geometry: SurfaceGeometry, handle: NativeHandle|null, api: string|null, generation: int}> */
    public array $prepared_on = [];

    private ?DrawingSurface $surface = null;

    public function prepareOn(DrawingSurface $surface): bool
    {
        $geometry = $surface->geometry();
        $results = !is_null($geometry) && $this->prepare(new SurfaceGeometry($geometry->width, $geometry->height, $geometry->scale));

        if ($results) {
            $this->surface = $surface;
            $this->prepared_on[] = [
                'geometry' => $geometry,
                'handle' => $surface->backing()?->handle,
                'api' => ($surface instanceof ShaderSurface) ? $surface->api : null,
                'generation' => $surface->generation(),
            ];
        }

        return $results;
    }

    public function surface(): ?DrawingSurface
    {
        return $this->surface;
    }
}
