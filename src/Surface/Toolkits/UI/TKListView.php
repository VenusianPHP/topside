<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Contracts\Toolkits\UI\TKListView as ListViewContract;
use Surface\Contracts\Toolkits\Mail\Views\ItemActivated;

abstract class TKListView extends TKPrimitive implements ListViewContract
{
    /** @var list<ListRow> */
    protected array $rows;

    protected ?string $selected = null;

    /**
     * @param list<ListRow> $rows
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $rows = [],
    ) {
        $this->rows = array_values($rows);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * @param list<ListRow> $rows
     */
    abstract protected function applyRows(array $rows): void;

    abstract protected function applySelected(?string $id): void;

    public function rows(): array { return $this->rows; }

    public function setRows(array $rows): static
    {
        $this->guardLive();
        $this->rows = array_values($rows);
        $this->quietly(fn () => $this->applyRows($this->rows));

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
