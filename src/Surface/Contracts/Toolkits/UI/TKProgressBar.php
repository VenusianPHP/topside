<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKProgressBar extends TKPrimitive
{
    public function fraction(): ?float;

    public function setFraction(?float $fraction): static;
}
