<?php

namespace Surface\Contracts\Drawing\StateMachines;

abstract class SurfaceState
{
    public readonly AttachmentStatus $status;

    public function __construct(AttachmentStatus $status)
    {
        $this->status = $status;
    }
}
