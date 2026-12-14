<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKToggle extends TKPrimitive
{
    public function isOn(): bool;

    public function setOn(bool $on): static;
}
