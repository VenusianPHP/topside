<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKCheckbox;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Checkbox extends Element
{
    public function __construct(
        private string $label = '',
        private bool $checked = false,
    ) {}

    public static function make(string $label = '', bool $checked = false): self
    {
        return new self($label, $checked);
    }

    public function checked(bool $checked = true): self
    {
        $this->checked = $checked;

        return $this;
    }

    public function onChange(Closure $handler): self
    {
        $this->handlers['change'] = $handler;

        return $this;
    }

    public function kind(): string { return 'checkbox'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->checkbox($name, $this->label, $this->checked);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKCheckbox) {
            if (!$before instanceof self || $before->label !== $this->label) {
                $primitive->setLabel($this->label);
            }
            if (!$before instanceof self || $before->checked !== $this->checked) {
                $primitive->setChecked($this->checked);
            }
        }
    }
}
