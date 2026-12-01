<?php

namespace Surface\Graphics\Drivers\C;

use Surface\Contracts\Graphics\Node;
use Surface\Graphics\Recorders\CDrawListRecorder;
use WeakReference;

/**
 * A node of the c driver: its recorder and its one parent. The topside node is made once, when the node is made, and
 * is what a reader is handed. The parent is held weakly, as the store's node does not keep its group alive.
 */
abstract class CNode implements Node
{
    private ?WeakReference $parent = null;

    public function __construct(public readonly CDrawListRecorder $recorder) {}

    /** The group that holds this node, or null. */
    public function parent(): ?CGroup
    {
        return $this->parent?->get();
    }

    /** Called by the group that took this node. */
    public function adopted(CGroup $group): void
    {
        $this->parent = WeakReference::create($group);
    }

    /** Called by the group that let this node go. */
    public function orphaned(): void
    {
        $this->parent = null;
    }
}
