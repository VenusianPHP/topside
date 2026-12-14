<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TreeNode;
use Surface\Contracts\Toolkits\UI\TKTree as TreeContract;
use Surface\Contracts\Toolkits\Mail\Views\NodeSelected;

abstract class TKTree extends TKPrimitive implements TreeContract
{
    /** @var list<TreeNode> */
    protected array $nodes;

    protected ?string $selected = null;

    /**
     * @param list<TreeNode> $nodes
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $nodes = [],
    ) {
        $this->nodes = array_values($nodes);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * @param list<TreeNode> $nodes
     */
    abstract protected function applyNodes(array $nodes): void;

    abstract protected function applySelected(?string $id): void;

    public function nodes(): array { return $this->nodes; }

    public function setNodes(array $nodes): static
    {
        $this->guardLive();
        $this->nodes = array_values($nodes);
        $this->quietly(fn () => $this->applyNodes($this->nodes));

        return $this;
    }

    public function selected(): ?string { return $this->selected; }

    public function setSelected(?string $id): static
    {
        $this->guardLive();
        if ($this->selected !== $id) {
            $this->selected = $id;
            $this->quietly(fn () => $this->applySelected($id));
        }

        return $this;
    }

    protected function nodeSelected(string $id): void
    {
        if ($this->selected === $id) {
            return;
        }

        $this->selected = $id;
        $this->post(new NodeSelected($this->kit->name(), $this->path(), $this->uuid(), $id));
    }
}
