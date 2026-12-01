<?php

namespace Surface\Contracts\Graphics;

interface Node
{
    /** Changes whenever this node, or anything under it, changes. */
    public function revision(): int;

    public function read(SceneReader $reader): void;
}