<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKTextArea extends TKPrimitive
{
    public function value(): string;

    public function setValue(string $value): static;

    public function isReadOnly(): bool;

    public function setReadOnly(bool $readOnly): static;
}
