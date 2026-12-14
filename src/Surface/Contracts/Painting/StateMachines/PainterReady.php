<?php

namespace Surface\Contracts\Painting\StateMachines;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingStatus;

final class PainterReady extends PainterState
{
    public function __construct(SurfaceGeometry $geometry, ?PixelMemory $memory = null)
    {
        parent::__construct(PaintingStatus::READY, $geometry, $memory);
    }
}
