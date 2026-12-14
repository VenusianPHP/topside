<?php

namespace Surface\Contracts\Toolkits\UI;

final readonly class TreeNode
{
    /**
     * @param list<TreeNode> $children
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $children = [],
        public bool $expanded = false,
    ) {}
}
