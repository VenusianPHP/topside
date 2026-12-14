<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKTextInput;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class TextInput extends Element
{
    private bool $secret = false;

    private bool $borderless = false;

    public function __construct(
        private string $value = '',
        private ?string $placeholder = null,
    ) {}

    public static function make(string $value = '', ?string $placeholder = null): self
    {
        return new self($value, $placeholder);
    }

    public function placeholder(?string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function secret(bool $secret = true): self
    {
        $this->secret = $secret;

        return $this;
    }

    public function borderless(bool $borderless = true): self
    {
        $this->borderless = $borderless;

        return $this;
    }

    public function onChange(Closure $handler): self
    {
        $this->handlers['change'] = $handler;

        return $this;
    }

    public function onSubmit(Closure $handler): self
    {
        $this->handlers['submit'] = $handler;

        return $this;
    }

    public function kind(): string { return 'textInput'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->textInput($name, $this->value, $this->placeholder);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKTextInput) {
            if (!$before instanceof self || $before->value !== $this->value) {
                $primitive->setValue($this->value);
            }
            if (!$before instanceof self || $before->placeholder !== $this->placeholder) {
                $primitive->setPlaceholder($this->placeholder);
            }
        }

        parent::apply($primitive, $before);
    }
}
