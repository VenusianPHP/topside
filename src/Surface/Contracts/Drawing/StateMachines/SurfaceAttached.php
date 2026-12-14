<?php

namespace Surface\Contracts\Drawing\StateMachines;

use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;

class SurfaceAttached extends SurfaceState
{
    public function __construct(
        public readonly SurfaceGeometry $geometry,
        public readonly SurfaceBacking $backing,
    ) {
        parent::__construct(AttachmentStatus::ATTACHED);
    }
}
