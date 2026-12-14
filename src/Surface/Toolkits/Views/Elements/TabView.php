<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class TabView extends Element
{
    /** @param list<string> $titles */
    public function __construct(
        private array $titles = [],
        private int $selected = 0,
    ) {}

    /** @param list<string> $titles */
    public static function make(array $titles = [], int $selected = 0): self { return new self($titles, $selected); }

    public function selected(int $index): self { $this->selected = $index; return $this; }

    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function kind(): string { return 'tabView'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->tabView($name, $this->titles, $this->selected); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKTabView) {
            if (!$before instanceof self || $before->titles !== $this->titles) { $primitive->setTitles($this->titles); }
            if (!$before instanceof self || $before->selected !== $this->selected) { $primitive->setSelected($this->selected); }
        }
    }
}
