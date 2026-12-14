<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKFixed extends TKPrimitiveGroup
{
    public function placeChild(TKPrimitive $child, int $x, int $y, ?int $width = null, ?int $height = null): static;
}
