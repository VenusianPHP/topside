<?php

namespace Surface\Contracts\Graphics;

interface SceneReader
{
    public function enter(Group $group): void;

    public function leave(Group $group): void;

    public function picture(Picture $picture): void;
}