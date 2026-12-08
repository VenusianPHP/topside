<?php

namespace Surface\Graphics;

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Graphics\Drivers\C\CFrameManifest;
use Surface\Graphics\Drivers\PHP\PHPFrameManifest;

/**
 * What an engine is handed: one tree's list, as the recorder that holds it keeps it. A recorder's list() makes it.
 * An engine calls these methods and each asks the recorder's own list once, whatever the tree holds. A draw list
 * keeps its own memory for changed(), so two draw lists of one tree answer apart.
 */
final class DrawList
{
    /** @var array{int, bool}|null the revision runs() was last worked out for, and its answer */
    private ?array $runs = null;

    /** @var array{int, bool}|null the revision images() was last worked out for, and its answer */
    private ?array $images = null;

    public function __construct(private readonly PHPFrameManifest|CFrameManifest $manifest) {}

    /** Walks the tree in paint order, calling $reader for each group and picture. */
    public function read(SceneReader $reader): void
    {
        $this->manifest->read($reader);
    }

    /**
     * The rects where the tree differs from the last time this draw list was asked: the old and the new box of each
     * picture that was added, removed, moved, reordered or changed, from its bounds through the transforms above it,
     * the root's own included. Everything on the first call; an empty list when nothing differs.
     *
     * @return list<array{float, float, float, float}> x, y, width, height
     *
     * @throws GraphicsException When transforms multiply past a finite number; what was seen last time stays.
     */
    public function changed(): array
    {
        return $this->manifest->changed();
    }

    /** Changes whenever anything in the tree changes. */
    public function revision(): int
    {
        return $this->manifest->revision();
    }

    /** Whether a picture in the tree recorded a glyph run; worked out once for each revision. */
    public function runs(): bool
    {
        $revision = $this->manifest->revision();
        if (is_null($this->runs) || $this->runs[0] !== $revision) {
            $this->runs = [$revision, $this->manifest->runs()];
        }

        return $this->runs[1];
    }

    /** Whether a picture in the tree recorded an image; worked out once for each revision. */
    public function images(): bool
    {
        $revision = $this->manifest->revision();
        if (is_null($this->images) || $this->images[0] !== $revision) {
            $this->images = [$revision, $this->manifest->images()];
        }

        return $this->images[1];
    }
}
