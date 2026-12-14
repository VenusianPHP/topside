<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKToggleButton extends TKPrimitive
{
    public function label(): string;

    public function setLabel(string $label): static;

    public function isPressed(): bool;

    public function setPressed(bool $pressed): static;
}
