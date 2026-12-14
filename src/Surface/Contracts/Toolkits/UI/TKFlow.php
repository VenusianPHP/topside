<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKFlow extends TKPrimitiveGroup
{
    public function spacing(): int;

    public function setSpacing(int $spacing): static;
}
