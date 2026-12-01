<?php

namespace Surface\Contracts\Graphics;

/** A leaf: recorded drawing calls. It never changes once recorded. */
interface Picture extends Node
{
    public function replay(PictureReader $reader): void;

    /** @return array{float, float, float, float}|null x, y, width, height; null when it draws nothing */
    public function bounds(): ?array;
}