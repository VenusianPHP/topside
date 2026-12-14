<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKSplitView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class SplitView extends Element
{
    public function __construct(
        private readonly bool $horizontal = true,
        private float $position = 0.5,
    ) {}

    public static function make(bool $horizontal = true, float $position = 0.5): self { return new self($horizontal, $position); }

    public function position(float $fraction): self { $this->position = $fraction; return $this; }

    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function kind(): string { return 'splitView'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->horizontal === $this->horizontal;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->splitView($name, $this->horizontal, $this->position); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKSplitView && (!$before instanceof self || $before->position !== $this->position)) {
            $primitive->setPosition($this->position);
        }
    }
}
