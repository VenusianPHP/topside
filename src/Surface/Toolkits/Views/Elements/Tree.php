<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TreeNode;
use Surface\Contracts\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Tree extends Element
{
    /** @param list<TreeNode> $nodes */
    public function __construct(
        private array $nodes = [],
        private ?string $selected = null,
    ) {}

    /** @param list<TreeNode> $nodes */
    public static function make(array $nodes = [], ?string $selected = null): self { return new self($nodes, $selected); }

    public function onSelect(Closure $handler): self { $this->handlers['select'] = $handler; return $this; }

    public function kind(): string { return 'tree'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->tree($name, $this->nodes); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKTree) {
            if (!$before instanceof self || $before->nodes != $this->nodes) { $primitive->setNodes($this->nodes); }
            if (!$before instanceof self || $before->selected !== $this->selected) { $primitive->setSelected($this->selected); }
        }
    }
}
