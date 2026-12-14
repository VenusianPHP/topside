<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKButton extends TKPrimitive
{
    public function label(): string;

    public function setLabel(string $label): static;
}
