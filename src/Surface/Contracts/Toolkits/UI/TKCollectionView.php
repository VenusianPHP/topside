<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKCollectionView extends TKPrimitive
{
    /**
     * @return list<CollectionItem>
     */
    public function items(): array;

    /**
     * @param list<CollectionItem> $items
     */
    public function setItems(array $items): static;

    public function selected(): ?string;

    public function setSelected(?string $id): static;
}
