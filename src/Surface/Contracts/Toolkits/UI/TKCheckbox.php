<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKCheckbox extends TKPrimitive
{
    public function label(): string;

    public function setLabel(string $label): static;

    public function isChecked(): bool;

    public function setChecked(bool $checked): static;
}
