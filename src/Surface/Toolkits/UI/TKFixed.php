<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;
use Surface\Contracts\Toolkits\UI\TKFixed as FixedContract;

abstract class TKFixed extends TKPrimitiveGroup implements FixedContract
{
    abstract protected function applyChildFrame(PrimitiveContract $child, int $x, int $y, ?int $width, ?int $height): void;

    public function placeChild(PrimitiveContract $child, int $x, int $y, ?int $width = null, ?int $height = null): static
    {
        $this->guardLive();
        $this->quietly(fn () => $this->applyChildFrame($child, $x, $y, $width, $height));

        return $this;
    }
}
