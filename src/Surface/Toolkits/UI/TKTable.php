<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TableColumn;
use Surface\Contracts\Toolkits\UI\TKTable as TableContract;
use Surface\Contracts\Toolkits\Mail\Views\RowSelected;

abstract class TKTable extends TKPrimitive implements TableContract
{
    /** @var list<TableColumn> */
    protected array $columns;

    /** @var list<array<string, string>> */
    protected array $rows;

    protected ?int $selectedRow = null;

    /**
     * @param list<TableColumn> $columns
     * @param list<array<string, string>> $rows
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $columns = [],
        array $rows = [],
    ) {
        $this->columns = array_values($columns);
        $this->rows = array_values($rows);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * @param list<TableColumn> $columns
     */
    abstract protected function applyColumns(array $columns): void;

    /**
     * @param list<array<string, string>> $rows
     */
    abstract protected function applyRows(array $rows): void;

    abstract protected function applySelectedRow(?int $index): void;

    public function columns(): array { return $this->columns; }

    public function setColumns(array $columns): static
    {
        $this->guardLive();
        $this->columns = array_values($columns);
        $this->quietly(fn () => $this->applyColumns($this->columns));

        return $this;
    }

    public function rows(): array { return $this->rows; }

    public function setRows(array $rows): static
    {
        $this->guardLive();
        $this->rows = array_values($rows);
        $this->quietly(fn () => $this->applyRows($this->rows));

        return $this;
    }

    public function selectedRow(): ?int { return $this->selectedRow; }

    public function setSelectedRow(?int $index): static
    {
        $this->guardLive();
        if ($this->selectedRow !== $index) {
            $this->selectedRow = $index;
            $this->quietly(fn () => $this->applySelectedRow($index));
        }

        return $this;
    }

    protected function rowSelected(int $index): void
    {
        if ($this->selectedRow === $index) {
            return;
        }

        $this->selectedRow = $index;
        $this->post(new RowSelected($this->kit->name(), $this->path(), $this->uuid(), $index));
    }
}
