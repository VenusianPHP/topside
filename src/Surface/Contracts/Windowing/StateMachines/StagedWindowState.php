<?php

namespace Surface\Contracts\Windowing\StateMachines;

use Surface\Contracts\Drawing\DrawingSurface;

class StagedWindowState extends WindowState
{
    /**
     * @param DrawingSurface|null $surface the surface attached to the stage, or null for a plain window
     */
    public function __construct(?DrawingSurface $surface = null)
    {
        parent::__construct(ProvisioningStatus::STAGED, $surface);
    }
}
