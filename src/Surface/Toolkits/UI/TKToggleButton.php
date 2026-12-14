<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKToggleButton as ToggleButtonContract;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;

abstract class TKToggleButton extends TKPrimitive implements ToggleButtonContract
{
    protected string $label;

    protected bool $pressed;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $label = '',
        bool $pressed = false,
    ) {
        $this->label = $label;
        $this->pressed = $pressed;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyLabel(string $label): void;

    abstract protected function applyPressed(bool $pressed): void;

    public function label(): string { return $this->label; }

    public function setLabel(string $label): static
    {
        $this->guardLive();
        if ($this->label !== $label) {
            $this->label = $label;
            $this->quietly(fn () => $this->applyLabel($label));
        }

        return $this;
    }

    public function isPressed(): bool { return $this->pressed; }

    public function setPressed(bool $pressed): static
    {
        $this->guardLive();
        if ($this->pressed !== $pressed) {
            $this->pressed = $pressed;
            $this->quietly(fn () => $this->applyPressed($pressed));
        }

        return $this;
    }

    protected function toggled(bool $pressed): void
    {
        if ($this->pressed === $pressed) {
            return;
        }

        $this->pressed = $pressed;
        $this->post(new Toggled($this->kit->name(), $this->path(), $this->uuid(), $pressed));
    }
}
