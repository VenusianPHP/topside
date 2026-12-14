<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKSpinner extends TKPrimitive
{
    public function isSpinning(): bool;

    public function setSpinning(bool $spinning): static;
}
