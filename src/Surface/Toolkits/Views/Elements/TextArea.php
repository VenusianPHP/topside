<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKTextArea;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class TextArea extends Element
{
    public function __construct(
        private string $value = '',
        private bool $readOnly = false,
    ) {}

    public static function make(string $value = '', bool $readOnly = false): self { return new self($value, $readOnly); }

    public function readOnly(bool $readOnly = true): self { $this->readOnly = $readOnly; return $this; }

    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function kind(): string { return 'textArea'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->textArea($name, $this->value); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKTextArea) {
            if (!$before instanceof self || $before->value !== $this->value) { $primitive->setValue($this->value); }
            if (!$before instanceof self || $before->readOnly !== $this->readOnly) { $primitive->setReadOnly($this->readOnly); }
        }
    }
}
