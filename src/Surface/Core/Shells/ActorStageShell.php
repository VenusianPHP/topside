<?php

namespace Surface\Core\Shells;

class ActorStageShell extends WindowedShell
{
    protected function getEngine(): ?string
    {
        return $this->app['config']['window-stages.default'];
    }
}