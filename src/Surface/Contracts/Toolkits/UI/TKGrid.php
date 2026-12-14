<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKGrid extends TKPrimitiveGroup
{
    public function columns(): int;

    public function spacing(): int;

    public function setSpacing(int $spacing): static;
}
