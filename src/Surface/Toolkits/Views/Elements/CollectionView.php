<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\CollectionItem;
use Surface\Contracts\Toolkits\UI\TKCollectionView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class CollectionView extends Element
{
    /** @param list<CollectionItem> $items */
    public function __construct(
        private array $items = [],
        private ?string $selected = null,
    ) {}

    /** @param list<CollectionItem> $items */
    public static function make(array $items = [], ?string $selected = null): self { return new self($items, $selected); }

    public function onActivate(Closure $handler): self { $this->handlers['activate'] = $handler; return $this; }

    public function kind(): string { return 'collectionView'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->collectionView($name, $this->items); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKCollectionView) {
            if (!$before instanceof self || $before->items != $this->items) { $primitive->setItems($this->items); }
            if (!$before instanceof self || $before->selected !== $this->selected) { $primitive->setSelected($this->selected); }
        }
    }
}
