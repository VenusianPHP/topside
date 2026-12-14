<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKTable extends TKPrimitive
{
    /**
     * @return list<TableColumn>
     */
    public function columns(): array;

    /**
     * @param list<TableColumn> $columns
     */
    public function setColumns(array $columns): static;

    /**
     * @return list<array<string, string>>
     */
    public function rows(): array;

    /**
     * @param list<array<string, string>> $rows
     */
    public function setRows(array $rows): static;

    public function selectedRow(): ?int;

    public function setSelectedRow(?int $index): static;
}
