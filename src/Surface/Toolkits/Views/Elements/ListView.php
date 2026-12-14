<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Contracts\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class ListView extends Element
{
    /** @param list<ListRow> $rows */
    public function __construct(
        private array $rows = [],
        private ?string $selected = null,
    ) {}

    /** @param list<ListRow> $rows */
    public static function make(array $rows = [], ?string $selected = null): self { return new self($rows, $selected); }

    public function onActivate(Closure $handler): self { $this->handlers['activate'] = $handler; return $this; }

    public function kind(): string { return 'listView'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->listView($name, $this->rows); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKListView) {
            if (!$before instanceof self || $before->rows != $this->rows) { $primitive->setRows($this->rows); }
            if (!$before instanceof self || $before->selected !== $this->selected) { $primitive->setSelected($this->selected); }
        }
    }
}
