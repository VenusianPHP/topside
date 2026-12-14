<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKDropdown extends TKPrimitive
{
    /**
     * @return list<string>
     */
    public function options(): array;

    /**
     * @param list<string> $options
     */
    public function setOptions(array $options): static;

    public function selected(): int;

    public function setSelected(int $index): static;
}
