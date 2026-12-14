<?php

namespace Surface\Contracts\Windowing\StateMachines;

class HybridWindowState extends WindowState
{
    public function __construct()
    {
        parent::__construct(ProvisioningStatus::HYBRID);
    }
}