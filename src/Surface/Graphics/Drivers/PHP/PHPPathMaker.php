<?php

namespace Surface\Graphics\Drivers\PHP;

use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Contracts\NutsAndBolts\PathMaker;

/**
 * Paths in blocks of the maker's own, which belong to no recorder, so their maker is 0. A path's memory lives as long
 * as the path or an owner it handed out holds its block.
 */
final class PHPPathMaker implements PathMaker
{
    private readonly PHPBlocks $blocks;

    /** @param int $blockSize How many kinds a block of path memory takes, and how many numbers. */
    public function __construct(int $blockSize = 4096)
    {
        $this->blocks = new PHPBlocks($blockSize);
    }

    public function path(): PathBuilder
    {
        $path = new PHPPath();
        $path->block = $this->blocks->current;

        return $path;
    }
}
