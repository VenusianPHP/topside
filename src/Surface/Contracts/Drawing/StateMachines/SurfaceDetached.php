<?php

namespace Surface\Contracts\Drawing\StateMachines;

class SurfaceDetached extends SurfaceState
{
    public function __construct()
    {
        parent::__construct(AttachmentStatus::DETACHED);
    }
}
