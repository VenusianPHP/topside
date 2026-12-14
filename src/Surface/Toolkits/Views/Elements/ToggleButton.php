<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKToggleButton;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class ToggleButton extends Element
{
    public function __construct(
        private string $label = '',
        private bool $pressed = false,
    ) {}

    public static function make(string $label = '', bool $pressed = false): self { return new self($label, $pressed); }

    public function pressed(bool $pressed = true): self { $this->pressed = $pressed; return $this; }

    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function kind(): string { return 'toggleButton'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->toggleButton($name, $this->label, $this->pressed); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKToggleButton) {
            if (!$before instanceof self || $before->label !== $this->label) { $primitive->setLabel($this->label); }
            if (!$before instanceof self || $before->pressed !== $this->pressed) { $primitive->setPressed($this->pressed); }
        }
    }
}
