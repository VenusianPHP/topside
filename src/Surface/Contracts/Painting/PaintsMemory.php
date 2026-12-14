<?php

namespace Surface\Contracts\Painting;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;

/**
 * Implemented by painters whose result is pixels in memory.
 */
interface PaintsMemory
{
    public function memory(): ?PixelMemory;

    public function geometry(): ?SurfaceGeometry;

    /**
     * @return list<PixelFormat>
     */
    public function formats(): array;

    /**
     * The rectangles, in pixels, that the last frame changed.
     *
     * @return list<Rect>
     */
    public function repainted(): array;
}
