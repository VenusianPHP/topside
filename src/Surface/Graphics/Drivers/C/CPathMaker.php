<?php

namespace Surface\Graphics\Drivers\C;

use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Contracts\NutsAndBolts\PathMaker;

/** Paths of the store that belong to no recorder: each its own, made by no recorder, so its maker is 0. */
final class CPathMaker implements PathMaker
{
    public function path(): PathBuilder
    {
        return new CPath();
    }
}
