<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKComboBox as ComboBoxContract;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;

abstract class TKComboBox extends TKPrimitive implements ComboBoxContract
{
    protected string $value;

    /** @var list<string> */
    protected array $options;

    /**
     * @param list<string> $options
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $value = '',
        array $options = [],
    ) {
        $this->value = $value;
        $this->options = array_values($options);

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyValue(string $value): void;

    /**
     * @param list<string> $options
     */
    abstract protected function applyOptions(array $options): void;

    public function value(): string { return $this->value; }

    public function setValue(string $value): static
    {
        $this->guardLive();
        if ($this->value !== $value) {
            $this->value = $value;
            $this->quietly(fn () => $this->applyValue($value));
        }

        return $this;
    }

    public function options(): array { return $this->options; }

    public function setOptions(array $options): static
    {
        $this->guardLive();
        $values = array_values($options);
        if ($this->options !== $values) {
            $this->options = $values;
            $this->quietly(fn () => $this->applyOptions($values));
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
}
