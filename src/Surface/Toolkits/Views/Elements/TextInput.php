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

    private bool $search = false;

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

    public function search(bool $search = true): self
    {
        $this->search = $search;

        return $this;
    }

    public function onChange(Closure $handler): self
    {
        $this->handlers['change'] = $handler;

        return $this;
    }

    public function onFocus(Closure $handler): self
    {
        $this->handlers['focus'] = $handler;

        return $this;
    }

    public function onBlur(Closure $handler): self
    {
        $this->handlers['blur'] = $handler;

        return $this;
    }

    public function onSubmit(Closure $handler): self
    {
        $this->handlers['submit'] = $handler;

        return $this;
    }

    /**
     * @param Closure(): void $handler called when Escape is pressed in the field, which leaves what was typed in it
     */
    public function onCancel(Closure $handler): self
    {
        $this->handlers['cancel'] = $handler;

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
            if (!$before instanceof self || $before->secret !== $this->secret) {
                $primitive->setSecret($this->secret);
            }
            if (!$before instanceof self || $before->borderless !== $this->borderless) {
                $primitive->setBorderless($this->borderless);
            }
            if (!$before instanceof self || $before->search !== $this->search) {
                $primitive->setSearch($this->search);
            }
        }

        parent::apply($primitive, $before);
    }
}
