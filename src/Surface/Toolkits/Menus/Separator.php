<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\BarNodeKind;

final readonly class Separator implements MenuNode
{
    public static function make(): self
    {
        return new self();
    }

    public function kind(): BarNodeKind
    {
        return BarNodeKind::SEPARATOR;
    }

    public function key(): ?string
    {
        return null;
    }

    public function shownOn(bool $mac): bool
    {
        return true;
    }
}
