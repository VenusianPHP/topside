<?php

namespace Surface\Graphics\Drivers\C;

use DrawGroup;
use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Node;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Graphics\Recorders\CDrawListRecorder;

/**
 * A branch of the c driver. The tree, the settings and the revision are the store's group's; the nodes added here are
 * held beside it, in the same order, so a walk hands a reader the nodes the author holds.
 */
final class CGroup extends CNode implements Group
{
    public readonly DrawGroup $native;

    /** @var CPicture */
    private array $children = [];

    public function __construct(CDrawListRecorder $recorder)
    {
        parent::__construct($recorder);
        $this->native = new DrawGroup();
    }

    public function revision(): int
    {
        return $this->native->revision();
    }

    public function add(Node $node): static
    {
        $this->recorder->checkAdd($this, $node);
        /** @var CGroup|CPicture $node */
        $this->native->attach($node->native);
        $this->children[] = $node;
        $node->adopted($this);

        return $this;
    }

    /** A node this group does not hold is left alone. */
    public function remove(Node $node): static
    {
        $at = array_search($node, $this->children, true);
        if ($at === false) {
            return $this;
        }
        /** @var CGroup|CPicture $node */
        $this->native->detach($node->native);
        array_splice($this->children, $at, 1);
        $node->orphaned();

        return $this;
    }

    public function children(): array
    {
        return $this->children;
    }

    /** A transform with the components the group already has changes nothing. */
    public function setTransform(?Matrix $transform): static
    {
        $components = $this->recorder->checkTransform($transform);
        $this->native->setMatrix($components === null ? null : ($transform instanceof CMatrix ? $transform : new CMatrix(...$components)));

        return $this;
    }

    /**
     * The clip is a path of this recorder's, any other outline refused. The store keeps it as it is now: a later
     * lineTo() on it leaves this clip as it was set. A clip with the segments the group already has changes nothing.
     */
    public function setClip(?Outline $clip): static
    {
        if ($clip !== null && (! $clip instanceof CPath || $clip->maker !== $this->recorder->serial)) {
            throw GraphicsException::foreignOutline();
        }
        $this->native->setClipPath($clip);

        return $this;
    }

    /** The opacity the group already has changes nothing. */
    public function setOpacity(float $opacity): static
    {
        $this->native->setOpacity($this->recorder->checkOpacity($opacity));

        return $this;
    }

    public function transform(): ?Matrix
    {
        return $this->native->matrix();
    }

    public function clip(): ?Outline
    {
        return $this->native->clipPath();
    }

    public function opacity(): float
    {
        return $this->native->opacity();
    }

    public function read(SceneReader $reader): void
    {
        $reader->enter($this);
        foreach ($this->children as $child) {
            $child->read($reader);
        }
        $reader->leave($this);
    }
}
