<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class ScrollView extends Element
{
    private int $spacing = 0;

    public function __construct(
        private readonly bool $horizontal = false,
        private readonly bool $vertical = true,
    ) {}

    public static function make(bool $horizontal = false, bool $vertical = true): self { return new self($horizontal, $vertical); }

    public function spacing(int $spacing): self
    {
        $this->spacing = $spacing;

        return $this;
    }

    public function onResized(Closure $handler): self
    {
        $this->handlers['resized'] = $handler;

        return $this;
    }

    public function kind(): string { return 'scrollView'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->horizontal === $this->horizontal && $other->vertical === $this->vertical;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->scrollView($name, $this->horizontal, $this->vertical); }
}
