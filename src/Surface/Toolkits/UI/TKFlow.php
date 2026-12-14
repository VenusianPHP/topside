<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKFlow as FlowContract;

abstract class TKFlow extends TKPrimitiveGroup implements FlowContract
{
    protected int $spacing;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        int $spacing = 0,
    ) {
        $this->spacing = max(0, $spacing);

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applySpacing(int $spacing): void;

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
