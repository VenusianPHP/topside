<?php

namespace Surface\Contracts\Graphics;

use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;

/** A branch: what it sets applies to everything under it. */
interface Group extends Node
{
    public function add(Node $node): static;

    public function remove(Node $node): static;

    /** @return list<Node> */
    public function children(): array;

    public function setTransform(?Matrix $transform): static;

    /** The clip is the inside of the path by the non-zero rule. It lies under the group's transform. */
    public function setClip(?Outline $clip): static;

    public function setOpacity(float $opacity): static;

    /** The transform of everything under the group, or null when it has none. */
    public function transform(): ?Matrix;

    /** The clip of everything under the group, or null when it has none. It lies under the group's transform. */
    public function clip(): ?Outline;

    /** How opaque everything under the group is, 0 to 1; a new group's is 1. */
    public function opacity(): float;
}