<?php

namespace Surface\Graphics\Drivers\C;

use DrawComparison;
use DrawListException;
use Surface\Contracts\Graphics\SceneReader;

/**
 * The c recorder's list for one tree: the topside nodes a walk hands a reader, and the store's comparison of the
 * tree, which keeps what it held the last time. It implements no contract; a DrawList holds it and asks it.
 */
final class CFrameManifest
{
    private readonly DrawComparison $comparison;

    public function __construct(private readonly CGroup $root)
    {
        $this->comparison = new DrawComparison($root->native);
    }

    public function read(SceneReader $reader): void
    {
        $this->root->read($reader);
    }

    public function revision(): int
    {
        return $this->root->revision();
    }

    /** Whether a picture in the tree recorded a glyph run: the store walks it. */
    public function runs(): bool
    {
        return $this->root->native->holdsGlyphs();
    }

    /** Whether a picture in the tree recorded an image: the store walks it. */
    public function images(): bool
    {
        return $this->root->native->holdsImages();
    }

    /** @return list<array{float, float, float, float}> x, y, width, height */
    public function changed(): array
    {
        try {
            return $this->comparison->differences();
        } catch (DrawListException $e) {
            throw CRefusals::of($e);
        }
    }
}
