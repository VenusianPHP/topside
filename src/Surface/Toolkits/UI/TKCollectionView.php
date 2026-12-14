<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\CollectionItem;
use Surface\Contracts\Toolkits\UI\TKCollectionView as CollectionViewContract;
use Surface\Contracts\Toolkits\Mail\Views\ItemActivated;

abstract class TKCollectionView extends TKPrimitive implements CollectionViewContract
{
    /** @var list<CollectionItem> */
    protected array $items;

    protected ?string $selected = null;

    /**
     * @param list<CollectionItem> $items
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $items = [],
    ) {
        $this->items = array_values($items);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * @param list<CollectionItem> $items
     */
    abstract protected function applyItems(array $items): void;

    abstract protected function applySelected(?string $id): void;

    public function items(): array { return $this->items; }

    public function setItems(array $items): static
    {
        $this->guardLive();
        $this->items = array_values($items);
        $this->quietly(fn () => $this->applyItems($this->items));

        return $this;
    }

    public function selected(): ?string { return $this->selected; }

    public function setSelected(?string $id): static
    {
        $this->guardLive();
        if ($this->selected !== $id) {
            $this->selected = $id;
            $this->quietly(fn () => $this->applySelected($id));
        }

        return $this;
    }

    protected function activated(string $id): void
    {
        $this->selected = $id;
        $this->post(new ItemActivated($this->kit->name(), $this->path(), $this->uuid(), $id));
    }
}
