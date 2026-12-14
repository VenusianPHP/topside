<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKComboBox extends TKPrimitive
{
    public function value(): string;

    public function setValue(string $value): static;

    /**
     * @return list<string>
     */
    public function options(): array;

    /**
     * @param list<string> $options
     */
    public function setOptions(array $options): static;
}
