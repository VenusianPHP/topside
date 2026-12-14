<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKListView extends TKPrimitive
{
    /**
     * @return list<ListRow>
     */
    public function rows(): array;

    /**
     * @param list<ListRow> $rows
     */
    public function setRows(array $rows): static;

    public function selected(): ?string;

    public function setSelected(?string $id): static;
}
