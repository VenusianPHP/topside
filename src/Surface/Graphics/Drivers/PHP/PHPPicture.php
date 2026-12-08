<?php

namespace Surface\Graphics\Drivers\PHP;

use Surface\Contracts\Graphics\GlyphReader;
use Surface\Contracts\Graphics\ImageReader;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Graphics\Boxes;
use Surface\Graphics\Recorders\PHPDrawListRecorder;
use Surface\NutsAndBolts\Affine;

/** A leaf of the php driver: the calls of one recording, which never change. */
final class PHPPicture extends PHPNode implements Picture
{
    private bool $measured = false;

    /** @var array{float, float, float, float}|null */
    private ?array $extent = null;

    /**
     * @param list<array{0: int, 1?: mixed, 2?: mixed, 3?: mixed, 4?: mixed}> $calls
     * @param bool $glyphs Whether a glyph run is among the calls, as the painter says.
     * @param bool $images Whether an image is, as the painter says.
     */
    public function __construct(
        PHPDrawListRecorder $recorder,
        private readonly array $calls,
        private readonly bool $glyphs,
        private readonly bool $images,
    ) {
        parent::__construct($recorder);
    }

    /**
     * The calls in the order they were recorded, with the values as they were recorded; a run only to a GlyphReader,
     * an image only to an ImageReader.
     */
    public function replay(PictureReader $reader): void
    {
        $runs = $reader instanceof GlyphReader;
        $images = $reader instanceof ImageReader;
        foreach ($this->calls as $call) {
            if (($call[0] === PHPPainter::GLYPHS && ! $runs) || ($call[0] === PHPPainter::IMAGE && ! $images)) {
                continue;
            }
            match ($call[0]) {
                PHPPainter::FILL => $reader->fill($call[1], $call[2], $call[3]),
                PHPPainter::STROKE => $reader->stroke($call[1], $call[2], $call[3]),
                PHPPainter::SAVE => $reader->save(),
                PHPPainter::RESTORE => $reader->restore(),
                PHPPainter::TRANSFORM => $reader->transform($call[1]),
                PHPPainter::CLIP => $reader->clip($call[1]),
                PHPPainter::GLYPHS => $reader->glyphs($call[1], $call[2]),
                PHPPainter::IMAGE => $reader->image($call[1], $call[2], $call[3], $call[4]),
            };
        }
    }

    public function holdsGlyphs(): bool
    {
        return $this->glyphs;
    }

    public function holdsImages(): bool
    {
        return $this->images;
    }

    public function bounds(): ?array
    {
        $extent = $this->extent();

        return $extent === null ? null : Boxes::rect($extent);
    }

    /**
     * The box of everything the picture draws, in its own space, as [x0, y0, x1, y1]: each outline's box through the
     * transforms recorded before it (save() and restore() kept), a stroke's grown by the stroke's reach(), and each
     * glyph run's ink box and each image's size, or its part's, through them the same way; clips are ignored, so the
     * box is never smaller than what is drawn.
     *
     * @return array{float, float, float, float}|null
     */
    public function extent(): ?array
    {
        if ($this->measured) {
            return $this->extent;
        }
        $matrix = Affine::identity();
        $saved = [];
        $extent = null;
        foreach ($this->calls as $call) {
            switch ($call[0]) {
                case PHPPainter::SAVE:
                    $saved[] = $matrix;
                    break;
                case PHPPainter::RESTORE:
                    $matrix = array_pop($saved);
                    break;
                case PHPPainter::TRANSFORM:
                    $matrix = Boxes::product($matrix, $call[1]);
                    break;
                case PHPPainter::FILL:
                case PHPPainter::STROKE:
                    $box = $call[1]->bounds();
                    if ($box === null) {
                        break;
                    }
                    if ($call[0] === PHPPainter::STROKE) {
                        $box = Boxes::grown($box, $call[3]->reach());
                    }
                    $extent = Boxes::union($extent, Boxes::through($box, $matrix));
                    break;
                case PHPPainter::GLYPHS:
                    $box = $call[1]->box();
                    if (! is_null($box)) {
                        $extent = Boxes::union($extent, Boxes::through($box, $matrix));
                    }
                    break;
                case PHPPainter::IMAGE:
                    [$width, $height] = is_null($call[4]) ? $call[1]->size() : [$call[4][2], $call[4][3]];
                    $extent = Boxes::union($extent, Boxes::through([0.0, 0.0, (float) $width, (float) $height], $matrix));
                    break;
            }
        }
        $this->measured = true;

        return $this->extent = $extent;
    }

    public function read(SceneReader $reader): void
    {
        $reader->picture($this);
    }
}
