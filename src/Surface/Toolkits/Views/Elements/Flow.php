<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKFlow;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Flow extends Element
{
    public function __construct(
        private int $spacing = 0,
    ) {}

    public static function make(int $spacing = 0): self { return new self($spacing); }

    public function spacing(int $spacing): self { $this->spacing = $spacing; return $this; }

    public function kind(): string { return 'flow'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->flow($name, $this->spacing); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKFlow && (!$before instanceof self || $before->spacing !== $this->spacing)) {
            $primitive->setSpacing($this->spacing);
        }
    }
}
