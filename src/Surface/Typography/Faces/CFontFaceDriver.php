<?php

namespace Surface\Typography\Faces;

use LetterException;
use LetterFace;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Drivers\C\CMemory;
use ValueError;
use WeakReference;

/**
 * 'c': faces opened through the letters extension's LetterFace. While anything holds a face, the same source answers
 * the same face; when nothing holds it, the face is freed.
 */
class CFontFaceDriver extends FontFaceDriver
{
    /** @var array<string, WeakReference<CFontFace>> */
    private array $faces = [];

    /** @throws TypographyException When the letters extension is not loaded. */
    public function __construct()
    {
        CMemory::extension();
    }

    public function driver(): string
    {
        return 'c';
    }

    public function face(FontSource $source): FontFace
    {
        $key = $source->key();
        $held = isset($this->faces[$key]) ? $this->faces[$key]->get() : null;
        if (! is_null($held)) {
            return $held;
        }
        $this->faces = array_filter($this->faces, static fn (WeakReference $face): bool => ! is_null($face->get()));

        try {
            $native = new LetterFace($source->path, $source->index, $source->variations);
        } catch (LetterException|ValueError $refusal) {
            throw new TypographyException("Cannot open {$key}: {$refusal->getMessage()}", 0, $refusal);
        }

        $opened = new CFontFace($source, $native);
        $this->faces[$key] = WeakReference::create($opened);

        return $opened;
    }
}
