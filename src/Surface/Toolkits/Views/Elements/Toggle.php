<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKToggle;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Toggle extends Element
{
    public function __construct(
        private bool $on = false,
    ) {}

    public static function make(bool $on = false): self
    {
        return new self($on);
    }

    public function on(bool $on = true): self
    {
        $this->on = $on;

        return $this;
    }

    public function onChange(Closure $handler): self
    {
        $this->handlers['change'] = $handler;

        return $this;
    }

    public function kind(): string { return 'toggle'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->toggle($name, $this->on);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKToggle && (!$before instanceof self || $before->on !== $this->on)) {
            $primitive->setOn($this->on);
        }
    }
}
