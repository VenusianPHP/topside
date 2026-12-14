<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKToggle as ToggleContract;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;

abstract class TKToggle extends TKPrimitive implements ToggleContract
{
    protected bool $on;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        bool $on = false,
    ) {
        $this->on = $on;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyOn(bool $on): void;

    public function isOn(): bool
    {
        return $this->on;
    }

    public function setOn(bool $on): static
    {
        $this->guardLive();

        if ($this->on !== $on) {
            $this->on = $on;
            $this->quietly(fn () => $this->applyOn($on));
        }

        return $this;
    }

    protected function toggled(bool $on): void
    {
        if ($this->on === $on) {
            return;
        }

        $this->on = $on;
        $this->post(new Toggled($this->kit->name(), $this->path(), $this->uuid(), $on));
    }
}
