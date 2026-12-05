<?php

namespace Surface\Typography\Faces;

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Drivers\PHP\PHPMemory;
use WeakReference;

/**
 * 'php': faces opened by topside's pure-PHP OpenType reader over FFI memory, for development and cross-checking
 * against the c face. While anything holds a face, the same source answers the same face.
 */
class PHPFontFaceDriver extends FontFaceDriver
{
    /** @var array<string, WeakReference<PHPFontFace>> */
    private array $faces = [];

    /** @throws TypographyException When the ffi extension is not loaded. */
    public function __construct()
    {
        PHPMemory::ffi();
    }

    public function driver(): string
    {
        return 'php';
    }

    public function face(FontSource $source): FontFace
    {
        $key = $source->key();
        $held = isset($this->faces[$key]) ? $this->faces[$key]->get() : null;
        if (! is_null($held)) {
            return $held;
        }
        $this->faces = array_filter($this->faces, static fn (WeakReference $face): bool => ! is_null($face->get()));

        $opened = PHPFontFace::open($source);
        $this->faces[$key] = WeakReference::create($opened);

        return $opened;
    }
}
