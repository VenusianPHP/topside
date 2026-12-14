<?php

namespace Surface\Contracts\Windowing\StateMachines;

use Surface\Contracts\Drawing\DrawingSurface;

abstract class WindowState
{
    public readonly ProvisioningStatus $status;

    /**
     * The window's drawing surface: queued while unprovisioned, attached while staged, none while hybrid.
     */
    public readonly ?DrawingSurface $surface;

    public function __construct(ProvisioningStatus $status, ?DrawingSurface $surface = null)
    {
        $this->status = $status;
        $this->surface = $surface;
    }
}
