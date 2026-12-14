<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKSplitView extends TKPrimitiveGroup
{
    public function isHorizontal(): bool;

    public function position(): float;

    public function setPosition(float $fraction): static;
}
