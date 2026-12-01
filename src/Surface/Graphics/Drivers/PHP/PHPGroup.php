<?php

namespace Surface\Graphics\Drivers\PHP;

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Node;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\NutsAndBolts\Affine;

/** A branch of the php driver: its children in paint order, and the transform, clip and opacity that apply to them. */
final class PHPGroup extends PHPNode implements Group
{
    /** @var list<PHPNode> */
    private array $children = [];

    private ?Affine $transform = null;

    private ?PHPPath $clip = null;

    private float $opacity = 1.0;

    public function add(Node $node): static
    {
        $this->recorder->checkAdd($this, $node);
        /** @var PHPNode $node */
        $this->children[] = $node;
        $node->adopted($this);
        $this->touch();

        return $this;
    }

    /** A node this group does not hold is left alone. */
    public function remove(Node $node): static
    {
        $at = array_search($node, $this->children, true);
        if ($at === false) {
            return $this;
        }
        /** @var PHPNode $node */
        array_splice($this->children, $at, 1);
        $node->orphaned();
        $this->touch();

        return $this;
    }

    public function children(): array
    {
        return $this->children;
    }

    /** A transform with the components the group already has changes nothing. One that is no Affine is kept as one. */
    public function setTransform(?Matrix $transform): static
    {
        $components = $this->recorder->checkTransform($transform);
        if ($components === $this->transform?->toArray()) {
            return $this;
        }
        $this->transform = $components === null || $transform instanceof Affine ? $transform : new Affine(...$components);
        $this->touch();

        return $this;
    }

    /**
     * The clip is a path of this recorder's, any other outline refused. It is kept as it is now: a later lineTo() on
     * it leaves this clip as it was set. A clip with the same segments as the one the group holds, byte for byte,
     * changes nothing, and the group keeps the path it holds.
     */
    public function setClip(?Outline $clip): static
    {
        if ($clip !== null && (! $clip instanceof PHPPath || $clip->maker !== $this->recorder->serial)) {
            throw GraphicsException::foreignOutline();
        }
        /** @var PHPPath|null $clip */
        if ($clip === null ? $this->clip === null : $this->clip !== null && $this->clip->same($clip)) {
            return $this;
        }
        $this->clip = $clip?->kept();
        $this->touch();

        return $this;
    }

    /** The opacity the group already has changes nothing. */
    public function setOpacity(float $opacity): static
    {
        $opacity = $this->recorder->checkOpacity($opacity);
        if ($opacity === $this->opacity) {
            return $this;
        }
        $this->opacity = $opacity;
        $this->touch();

        return $this;
    }

    public function transform(): ?Affine
    {
        return $this->transform;
    }

    public function clip(): ?Outline
    {
        return $this->clip;
    }

    public function opacity(): float
    {
        return $this->opacity;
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
