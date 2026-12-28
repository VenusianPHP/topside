<?php

namespace Surface\Toolkits\UI;

use Surface\Toolkits\UI\Concerns\RunsAheadOfItsView;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKTextArea as TextAreaContract;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;

abstract class TKTextArea extends TKPrimitive implements TextAreaContract
{
    use RunsAheadOfItsView;

    protected string $value;

    protected bool $readOnly = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $value = '',
    ) {
        $this->value = $value;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyValue(string $value): void;

    abstract protected function applyReadOnly(bool $readOnly): void;

    public function value(): string { return $this->value; }

    public function setValue(string $value): static
    {
        $this->guardLive();
        if (!$this->isBehind($value) && $this->value !== $value) {
            $this->value = $value;
            $this->quietly(fn () => $this->applyValue($value));
        }

        return $this;
    }

    public function isReadOnly(): bool { return $this->readOnly; }

    public function setReadOnly(bool $readOnly): static
    {
        $this->guardLive();
        if ($this->readOnly !== $readOnly) {
            $this->readOnly = $readOnly;
            $this->quietly(fn () => $this->applyReadOnly($readOnly));
        }

        return $this;
    }

    protected function changed(string $value): void
    {
        if ($this->value === $value) {
            return;
        }

        $this->value = $value;
        $this->typedOn($value);
        $this->post(new TextChanged($this->kit->name(), $this->path(), $this->uuid(), $value));
    }
}
