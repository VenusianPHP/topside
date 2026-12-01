<?php

namespace Surface\Graphics\Recorders;

use Closure;
use DrawPicture;
use DrawRecording;
use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Node;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Graphics\DrawList;
use Surface\Graphics\Drivers\C\CFrameManifest;
use Surface\Graphics\Drivers\C\CGroup;
use Surface\Graphics\Drivers\C\CNode;
use Surface\Graphics\Drivers\C\COperands;
use Surface\Graphics\Drivers\C\CPainter;
use Surface\Graphics\Drivers\C\CPath;
use Surface\Graphics\Drivers\C\CPicture;

/**
 * The recorder over the native store: paths, operands, pictures and trees are kept in its memory, and a replay calls
 * the reader straight from it. A path from path() is built in the store as the author builds it.
 */
class CDrawListRecorder extends DrawListRecorder
{
    public readonly COperands $operands;

    /** @var list<CPainter> The painters of recordings not yet made into pictures, innermost last. */
    private array $painters = [];

    public function __construct()
    {
        parent::__construct();
        $this->operands = new COperands();
    }

    public function group(): Group
    {
        return new CGroup($this);
    }

    public function path(): PathBuilder
    {
        $path = new CPath();
        $path->maker = $this->serial;

        return $path;
    }

    public function list(Group $root): DrawList
    {
        if (! $root instanceof CGroup || ! $this->made($root)) {
            throw new GraphicsException('A node belongs to the recorder that made it; this one came from another.');
        }

        return new DrawList(new CFrameManifest($root));
    }

    /**
     * Records as every recorder does, and closes the painter afterward, whether the author's drawing returned or
     * threw: it takes no call once its picture is recorded. Painters of recordings made inside $draw close first.
     */
    public function record(Closure $draw): Picture
    {
        $open = count($this->painters);

        try {
            return parent::record($draw);
        } finally {
            while (count($this->painters) > $open) {
                array_pop($this->painters)->close();
            }
        }
    }

    protected function painter(): Painter
    {
        $painter = new CPainter(new DrawRecording(), $this->operands, $this->serial);
        $this->painters[] = $painter;

        return $painter;
    }

    protected function seal(Painter $painter): Picture
    {
        /** @var CPainter $painter */
        $painter->finish();

        return new CPicture($this, new DrawPicture($painter->recording));
    }

    protected function made(Node $node): bool
    {
        return $node instanceof CNode && $node->recorder === $this;
    }

    protected function parent(Node $node): ?Group
    {
        return $node instanceof CNode ? $node->parent() : null;
    }
}
