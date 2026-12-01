<?php

namespace Surface\Graphics\Recorders;

use Closure;
use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Node;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\Recorder;
use Surface\Contracts\NutsAndBolts\Matrix;

/**
 * What every recorder does the same way when a tree is put together: opacity and transforms are finite and in
 * range (checked when set), and a node has one parent, comes from this recorder, and never goes under itself.
 * A driver supplies storage only: the painter a picture is recorded into, the picture it becomes, its groups, who
 * made a node and who holds it, its paths, and its draw lists.
 */
abstract class DrawListRecorder implements Recorder
{
    /** How many recorders this process has made. */
    private static int $count = 0;

    /** This recorder's number, never given to another: its paths carry it. */
    public readonly int $serial;

    public function __construct()
    {
        $this->serial = ++self::$count;
    }

    /**
     * Runs $draw against the driver's painter and returns the picture the driver makes of what was recorded.
     *
     * @throws GraphicsException When the driver refuses what was recorded.
     */
    public function record(Closure $draw): Picture
    {
        $painter = $this->painter();
        $draw($painter);

        return $this->seal($painter);
    }

    /**
     * The opacity a group is given, when it is a finite number from 0 to 1.
     *
     * @throws GraphicsException When it is not.
     */
    final public function checkOpacity(float $opacity): float
    {
        if (! is_finite($opacity) || $opacity < 0.0 || $opacity > 1.0) {
            throw new GraphicsException('Opacity is a number from 0 to 1, got '.var_export($opacity, true).'.');
        }

        return $opacity;
    }

    /**
     * The components of the transform a group is given, when every one is finite; none for no transform. The
     * transform is asked once, so what is checked is what a driver keeps.
     *
     * @return array{float, float, float, float, float, float}|null
     *
     * @throws GraphicsException When one is not.
     */
    final public function checkTransform(?Matrix $transform): ?array
    {
        $components = $transform?->toArray();
        foreach ($components ?? [] as $component) {
            if (! is_finite($component)) {
                throw new GraphicsException('A transform takes finite numbers, got '.var_export($component, true).'.');
            }
        }

        return $components;
    }

    /**
     * That $child may be added to $parent: this recorder made it, it is not $parent or a group $parent is under,
     * and no group holds it yet.
     *
     * @throws GraphicsException When it may not.
     */
    final public function checkAdd(Group $parent, Node $child): void
    {
        if (! $this->made($child)) {
            throw new GraphicsException('A node belongs to the recorder that made it; this one came from another.');
        }
        for ($above = $parent; $above !== null; $above = $this->parent($above)) {
            if ($above === $child) {
                throw new GraphicsException('A group does not go under itself or under a group inside it.');
            }
        }
        if ($this->parent($child) !== null) {
            throw new GraphicsException('A node has one parent; remove it from its group before adding it to another.');
        }
    }

    /** An empty painter that stores the calls of one picture: the one the author draws with. */
    abstract protected function painter(): Painter;

    /** The picture made of what $painter, a painter this driver's painter() made, was given. */
    abstract protected function seal(Painter $painter): Picture;

    /** Whether this recorder made $node. */
    abstract protected function made(Node $node): bool;

    /** The group that holds $node, or null when none does; $node is one this recorder made. */
    abstract protected function parent(Node $node): ?Group;
}
