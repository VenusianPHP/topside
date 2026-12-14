<?php

namespace Surface\Contracts\Toolkits\Menus;

interface MenuNode
{
    public function kind(): BarNodeKind;

    public function key(): ?string;

    public function shownOn(bool $mac): bool;
}
