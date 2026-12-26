<?php

namespace Surface\Toolkits\Menus;

use Closure;
use Surface\Toolkits\Kit;
use Surface\Contracts\Toolkits\UI\TKPrimitive;

/**
 * A menu asked for at a point of a primitive, from then until it is answered. The point is in points from
 * the primitive's upper-left corner.
 */
final readonly class ContextMenu
{
    /**
     * @param (Closure(\Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed): void)|null $answered
     */
    public function __construct(
        public Kit $kit,
        public TKPrimitive $on,
        public Menu $menu,
        public float $x,
        public float $y,
        public ?Closure $answered = null,
    ) {}

    /**
     * Whether the menu has an item to show, apart from its separators.
     */
    public function hasItems(bool $mac): bool
    {
        return array_any(
            $this->menu->items,
            static fn ($node): bool => !$node instanceof Separator && $node->shownOn($mac),
        );
    }
}
