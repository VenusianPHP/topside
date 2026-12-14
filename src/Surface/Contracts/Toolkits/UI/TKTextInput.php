<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKTextInput extends TKPrimitive
{
    public function value(): string;

    public function setValue(string $value): static;

    public function placeholder(): ?string;

    public function setPlaceholder(?string $placeholder): static;
}
