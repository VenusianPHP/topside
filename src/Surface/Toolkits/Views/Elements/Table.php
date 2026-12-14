<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TableColumn;
use Surface\Contracts\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Table extends Element
{
    /**
     * @param list<TableColumn> $columns
     * @param list<array<string, string>> $rows
     */
    public function __construct(
        private array $columns = [],
        private array $rows = [],
        private ?int $selectedRow = null,
    ) {}

    /**
     * @param list<TableColumn> $columns
     * @param list<array<string, string>> $rows
     */
    public static function make(array $columns = [], array $rows = [], ?int $selectedRow = null): self { return new self($columns, $rows, $selectedRow); }

    public function onSelect(Closure $handler): self { $this->handlers['select'] = $handler; return $this; }

    public function kind(): string { return 'table'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->table($name, $this->columns, $this->rows); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKTable) {
            if (!$before instanceof self || $before->columns != $this->columns) { $primitive->setColumns($this->columns); }
            if (!$before instanceof self || $before->rows !== $this->rows) { $primitive->setRows($this->rows); }
            if (!$before instanceof self || $before->selectedRow !== $this->selectedRow) { $primitive->setSelectedRow($this->selectedRow); }
        }
    }
}
