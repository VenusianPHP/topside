<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKTabView extends TKPrimitiveGroup
{
    public function selected(): int;

    public function setSelected(int $index): static;

    /**
     * @return list<string>
     */
    public function titles(): array;

    /**
     * @param list<string> $titles
     */
    public function setTitles(array $titles): static;
}
