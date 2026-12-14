<?php

namespace Surface\Contracts\Painting\StateMachines;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingStatus;

abstract class PainterState
{
    public readonly PaintingStatus $status;

    public readonly ?SurfaceGeometry $geometry;

    public readonly ?PixelMemory $memory;

    public function __construct(
        PaintingStatus $status,
        ?SurfaceGeometry $geometry = null,
        ?PixelMemory $memory = null,
    ) {
        $this->status = $status;
        $this->geometry = $geometry;
        $this->memory = $memory;
    }
}
