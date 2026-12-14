<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKGrid;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Grid extends Element
{
    public function __construct(
        private readonly int $columns = 2,
        private int $spacing = 0,
    ) {}

    public static function make(int $columns = 2, int $spacing = 0): self { return new self($columns, $spacing); }

    public function spacing(int $spacing): self { $this->spacing = $spacing; return $this; }

    public function kind(): string { return 'grid'; }

    public function sameShape(Element $other): bool { return $other instanceof self && $other->columns === $this->columns; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->grid($name, $this->columns, $this->spacing); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKGrid && (!$before instanceof self || $before->spacing !== $this->spacing)) {
            $primitive->setSpacing($this->spacing);
        }
    }
}
