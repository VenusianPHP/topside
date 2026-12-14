<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKCheckbox as CheckboxContract;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;

abstract class TKCheckbox extends TKPrimitive implements CheckboxContract
{
    protected string $label;

    protected bool $checked;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $label = '',
        bool $checked = false,
    ) {
        $this->label = $label;
        $this->checked = $checked;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyLabel(string $label): void;

    abstract protected function applyChecked(bool $checked): void;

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

    public function isChecked(): bool
    {
        return $this->checked;
    }

    public function setChecked(bool $checked): static
    {
        $this->guardLive();

        if ($this->checked !== $checked) {
            $this->checked = $checked;
            $this->quietly(fn () => $this->applyChecked($checked));
        }

        return $this;
    }

    protected function toggled(bool $checked): void
    {
        if ($this->checked === $checked) {
            return;
        }

        $this->checked = $checked;
        $this->post(new Toggled($this->kit->name(), $this->path(), $this->uuid(), $checked));
    }
}
