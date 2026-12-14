<?php

namespace Surface\Contracts\Windowing\StateMachines;

enum ProvisioningStatus
{
    case UNPROVISIONED;
    case STAGED;
    case HYBRID;
}