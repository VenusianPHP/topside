<?php

namespace Surface\Contracts\Windowing\StateMachines;

use Surface\Contracts\Drawing\DrawingSurface;

class WindowUnprovisioned extends WindowState
{
    /**
     * @param DrawingSurface|null $surface the surface queued for the next stage
     */
    public function __construct(?DrawingSurface $surface = null)
    {
        parent::__construct(ProvisioningStatus::UNPROVISIONED, $surface);
    }
}
