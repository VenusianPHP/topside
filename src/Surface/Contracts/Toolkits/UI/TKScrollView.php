<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKScrollView extends TKPrimitiveGroup
{
    public function horizontal(): bool;

    public function vertical(): bool;

    /**
     * @return array{0: int, 1: int}
     */
    public function offset(): array;

    /**
     * @return array{0: int, 1: int}
     */
    public function viewport(): array;
}
