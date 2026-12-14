<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKComboBox;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class ComboBox extends Element
{
    /** @param list<string> $options */
    public function __construct(
        private string $value = '',
        private array $options = [],
    ) {}

    /** @param list<string> $options */
    public static function make(string $value = '', array $options = []): self { return new self($value, $options); }

    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function onSubmit(Closure $handler): self { $this->handlers['submit'] = $handler; return $this; }

    public function kind(): string { return 'comboBox'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->comboBox($name, $this->value, $this->options); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKComboBox) {
            if (!$before instanceof self || $before->value !== $this->value) { $primitive->setValue($this->value); }
            if (!$before instanceof self || $before->options !== $this->options) { $primitive->setOptions($this->options); }
        }
    }
}
