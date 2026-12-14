<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKSlider extends TKPrimitive
{
    public function min(): float;

    public function max(): float;

    public function value(): float;

    public function setValue(float $value): static;
}
