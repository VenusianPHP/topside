<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKTree extends TKPrimitive
{
    /**
     * @return list<TreeNode>
     */
    public function nodes(): array;

    /**
     * @param list<TreeNode> $nodes
     */
    public function setNodes(array $nodes): static;

    public function selected(): ?string;

    public function setSelected(?string $id): static;
}
