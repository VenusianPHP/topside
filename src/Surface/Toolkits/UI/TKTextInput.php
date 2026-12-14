<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKTextInput as TextInputContract;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;
use Surface\Contracts\Toolkits\Mail\Views\TextSubmitted;

abstract class TKTextInput extends TKPrimitive implements TextInputContract
{
    protected string $value;

    protected ?string $placeholder;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $value = '',
        ?string $placeholder = null,
    ) {
        $this->value = $value;
        $this->placeholder = $placeholder;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyValue(string $value): void;

    abstract protected function applyPlaceholder(?string $placeholder): void;

    public function value(): string
    {
        return $this->value;
    }

    public function setValue(string $value): static
    {
        $this->guardLive();

        if ($this->value !== $value) {
            $this->value = $value;
            $this->quietly(fn () => $this->applyValue($value));
        }

        return $this;
    }

    public function placeholder(): ?string
    {
        return $this->placeholder;
    }

    public function setPlaceholder(?string $placeholder): static
    {
        $this->guardLive();

        if ($this->placeholder !== $placeholder) {
            $this->placeholder = $placeholder;
            $this->quietly(fn () => $this->applyPlaceholder($placeholder));
        }

        return $this;
    }

    protected function changed(string $value): void
    {
        if ($this->value === $value) {
            return;
        }

        $this->value = $value;
        $this->post(new TextChanged($this->kit->name(), $this->path(), $this->uuid(), $value));
    }

    protected function submitted(string $value): void
    {
        $this->value = $value;
        $this->post(new TextSubmitted($this->kit->name(), $this->path(), $this->uuid(), $value));
    }
}
