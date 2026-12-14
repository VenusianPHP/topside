<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKGrid as GridContract;

abstract class TKGrid extends TKPrimitiveGroup implements GridContract
{
    protected int $columns;

    protected int $spacing;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        int $columns = 2,
        int $spacing = 0,
    ) {
        $this->columns = max(1, $columns);
        $this->spacing = max(0, $spacing);

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applySpacing(int $spacing): void;

    public function columns(): int { return $this->columns; }

    public function spacing(): int { return $this->spacing; }

    public function setSpacing(int $spacing): static
    {
        $this->guardLive();
        $spacing = max(0, $spacing);
        if ($this->spacing !== $spacing) {
            $this->spacing = $spacing;
            $this->quietly(fn () => $this->applySpacing($spacing));
        }

        return $this;
    }
}
