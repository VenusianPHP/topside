<?php

namespace Surface\Graphics\Recorders;

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Node;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Graphics\DrawList;
use Surface\Graphics\Drivers\PHP\PHPBlocks;
use Surface\Graphics\Drivers\PHP\PHPFrameManifest;
use Surface\Graphics\Drivers\PHP\PHPGroup;
use Surface\Graphics\Drivers\PHP\PHPNode;
use Surface\Graphics\Drivers\PHP\PHPPainter;
use Surface\Graphics\Drivers\PHP\PHPPath;
use Surface\Graphics\Drivers\PHP\PHPPicture;

/**
 * The recorder without the native store: nodes, calls and operands are PHP objects, and paths are kept in memory the
 * recorder allocates through the FFI extension.
 */
class PHPDrawListRecorder extends DrawListRecorder
{
    private readonly PHPBlocks $blocks;

    /** @param int $blockSize How many kinds a block of path memory takes, and how many numbers. */
    public function __construct(int $blockSize = 4096)
    {
        parent::__construct();
        $this->blocks = new PHPBlocks($blockSize);
    }

    public function group(): Group
    {
        return new PHPGroup($this);
    }

    public function path(): PathBuilder
    {
        $path = new PHPPath();
        $path->block = $this->blocks->current;
        $path->maker = $this->serial;

        return $path;
    }

    public function list(Group $root): DrawList
    {
        if (! $root instanceof PHPGroup || ! $this->made($root)) {
            throw new GraphicsException('A node belongs to the recorder that made it; this one came from another.');
        }

        return new DrawList(new PHPFrameManifest($root));
    }

    protected function painter(): Painter
    {
        return new PHPPainter($this->serial, $this->blocks);
    }

    protected function seal(Painter $painter): Picture
    {
        /** @var PHPPainter $painter */
        return new PHPPicture($this, $painter->calls(), $painter->holdsGlyphs(), $painter->holdsImages());
    }

    protected function made(Node $node): bool
    {
        return $node instanceof PHPNode && $node->recorder === $this;
    }

    protected function parent(Node $node): ?Group
    {
        return $node instanceof PHPNode ? $node->parent() : null;
    }
}
