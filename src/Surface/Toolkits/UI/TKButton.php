<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKButton as ButtonContract;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;

abstract class TKButton extends TKPrimitive implements ButtonContract
{
    protected string $label;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $label = '',
    ) {
        $this->label = $label;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyLabel(string $label): void;

    public function label(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->guardLive();

        if ($this->label !== $label) {
            $this->label = $label;
            $this->quietly(fn () => $this->applyLabel($label));
        }

        return $this;
    }

    protected function clicked(): void
    {
        $this->post(new ButtonClicked($this->kit->name(), $this->path(), $this->uuid()));
    }
}
