<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKSlider as SliderContract;
use Surface\Contracts\Toolkits\Mail\Views\ValueChanged;

abstract class TKSlider extends TKPrimitive implements SliderContract
{
    protected float $min;

    protected float $max;

    protected float $value;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        float $min = 0.0,
        float $max = 100.0,
        float $value = 0.0,
    ) {
        $this->min = $min;
        $this->max = max($min, $max);
        $this->value = max($this->min, min($this->max, $value));

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyValue(float $value): void;

    public function min(): float
    {
        return $this->min;
    }

    public function max(): float
    {
        return $this->max;
    }

    public function value(): float
    {
        return $this->value;
    }

    public function setValue(float $value): static
    {
        $this->guardLive();
        $clamped = max($this->min, min($this->max, $value));

        if ($this->value !== $clamped) {
            $this->value = $clamped;
            $this->quietly(fn () => $this->applyValue($clamped));
        }

        return $this;
    }

    protected function changed(float $value): void
    {
        $value = max($this->min, min($this->max, $value));
        if ($this->value === $value) {
            return;
        }

        $this->value = $value;
        $this->post(new ValueChanged($this->kit->name(), $this->path(), $this->uuid(), $this->value));
    }
}
