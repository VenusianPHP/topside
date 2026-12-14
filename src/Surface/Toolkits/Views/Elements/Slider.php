<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKSlider;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Slider extends Element
{
    public function __construct(
        private readonly float $min = 0.0,
        private readonly float $max = 100.0,
        private float $value = 0.0,
    ) {}

    public static function make(float $min = 0.0, float $max = 100.0, float $value = 0.0): self
    {
        return new self($min, $max, $value);
    }

    public function value(float $value): self
    {
        $this->value = $value;

        return $this;
    }

    public function onChange(Closure $handler): self
    {
        $this->handlers['change'] = $handler;

        return $this;
    }

    public function kind(): string { return 'slider'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->min === $this->min && $other->max === $this->max;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->slider($name, $this->min, $this->max, $this->value);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKSlider && (!$before instanceof self || $before->value !== $this->value)) {
            $primitive->setValue($this->value);
        }
    }
}
