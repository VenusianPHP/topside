<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Button extends Element
{
    private ?string $buttonStyle = null;

    private ?string $symbol = null;

    private ?string $icon = null;

    private string $iconPosition = 'leading';

    public function __construct(
        private string $label = '',
    ) {}

    public static function make(string $label = ''): self
    {
        return new self($label);
    }

    public function buttonStyle(?string $style): self
    {
        $this->buttonStyle = $style;

        return $this;
    }

    public function symbol(?string $symbol): self
    {
        $this->symbol = $symbol;

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function iconPosition(string $position): self
    {
        $this->iconPosition = $position;

        return $this;
    }

    public function onClick(Closure $handler): self
    {
        $this->handlers['click'] = $handler;

        return $this;
    }

    public function kind(): string { return 'button'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->button($name, $this->label);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKButton && (!$before instanceof self || $before->label !== $this->label)) {
            $primitive->setLabel($this->label);
        }

        parent::apply($primitive, $before);
    }
}
