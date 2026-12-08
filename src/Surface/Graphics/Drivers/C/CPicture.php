<?php

namespace Surface\Graphics\Drivers\C;

use DrawListException;
use DrawPicture;
use Surface\Contracts\Graphics\GlyphReader;
use Surface\Contracts\Graphics\ImageReader;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\ImageSampling;
use Surface\Graphics\Boxes;
use Surface\Graphics\Recorders\CDrawListRecorder;

/** A leaf of the c driver: it holds the store's picture. */
final class CPicture extends CNode implements Picture
{
    public function __construct(CDrawListRecorder $recorder, public readonly DrawPicture $native)
    {
        parent::__construct($recorder);
    }

    /** A picture never changes. */
    public function revision(): int
    {
        return 1;
    }

    /**
     * The store calls $reader once for each recorded call, with the operands it keeps. It records a fill rule as its
     * own constant, and a sampling, and is given here the value $reader takes for each. It hands a run over only to a
     * GlyphReader, and an image only to an ImageReader.
     */
    public function replay(PictureReader $reader): void
    {
        $this->native->replay(
            $reader,
            FillRule::NON_ZERO,
            FillRule::EVEN_ODD,
            $reader instanceof GlyphReader,
            $reader instanceof ImageReader,
            ImageSampling::SMOOTH,
            ImageSampling::NEAREST,
        );
    }

    public function holdsGlyphs(): bool
    {
        return $this->native->holdsGlyphs();
    }

    public function holdsImages(): bool
    {
        return $this->native->holdsImages();
    }

    public function bounds(): ?array
    {
        try {
            $box = $this->native->box();
        } catch (DrawListException $e) {
            throw CRefusals::of($e);
        }

        return $box === null ? null : Boxes::rect($box);
    }

    public function read(SceneReader $reader): void
    {
        $reader->picture($this);
    }
}
