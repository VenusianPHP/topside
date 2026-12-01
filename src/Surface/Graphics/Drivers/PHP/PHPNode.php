<?php

namespace Surface\Graphics\Drivers\PHP;

use Surface\Contracts\Graphics\Node;
use Surface\Graphics\Recorders\PHPDrawListRecorder;
use WeakReference;

/**
 * A node of the php driver: its recorder, its one parent and its revision. The parent is held weakly, so a group
 * and its children never keep each other alive.
 */
abstract class PHPNode implements Node
{
    protected int $revision = 1;

    private ?WeakReference $parent = null;

    public function __construct(public readonly PHPDrawListRecorder $recorder) {}

    public function revision(): int
    {
        return $this->revision;
    }

    /** The group that holds this node, or null. */
    public function parent(): ?PHPGroup
    {
        return $this->parent?->get();
    }

    /** Called by the group that took this node. */
    public function adopted(PHPGroup $group): void
    {
        $this->parent = WeakReference::create($group);
    }

    /** Called by the group that let this node go. */
    public function orphaned(): void
    {
        $this->parent = null;
    }

    /** Raises the revision of this node and of every group above it. */
    public function touch(): void
    {
        for ($node = $this; $node !== null; $node = $node->parent()) {
            $node->revision++;
        }
    }
}
