<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKSpinner as SpinnerContract;

abstract class TKSpinner extends TKPrimitive implements SpinnerContract
{
    protected bool $spinning;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        bool $spinning = true,
    ) {
        $this->spinning = $spinning;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applySpinning(bool $spinning): void;

    public function isSpinning(): bool { return $this->spinning; }

    public function setSpinning(bool $spinning): static
    {
        $this->guardLive();
        if ($this->spinning !== $spinning) {
            $this->spinning = $spinning;
            $this->quietly(fn () => $this->applySpinning($spinning));
        }

        return $this;
    }
}
