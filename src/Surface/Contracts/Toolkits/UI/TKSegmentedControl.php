<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKSegmentedControl extends TKPrimitive
{
    /**
     * @return list<string>
     */
    public function segments(): array;

    /**
     * @param list<string> $segments
     */
    public function setSegments(array $segments): static;

    public function selected(): int;

    public function setSelected(int $index): static;
}
