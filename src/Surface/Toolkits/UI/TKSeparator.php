<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKSeparator as SeparatorContract;

abstract class TKSeparator extends TKPrimitive implements SeparatorContract
{
    protected bool $horizontal;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        bool $horizontal = true,
    ) {
        $this->horizontal = $horizontal;

        parent::__construct($name, $kit, $parent);
    }

    public function isHorizontal(): bool
    {
        return $this->horizontal;
    }
}
