<?php

namespace Surface\Graphics\Drivers\PHP;

use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Contracts\NutsAndBolts\ImageSampling;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Contracts\NutsAndBolts\StrokeStyle;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Gradient;
use Surface\NutsAndBolts\Stroke;

/**
 * The php driver's store for one picture: each call as one list, in order. Nothing is drawn, flattened or put
 * through a matrix. It checks nothing it is given: its caller is trusted to hand it a path of this recorder's and to
 * pair save() and restore(), and what it is handed is recorded as it comes. A path is kept as it is now (a kept path:
 * the same range of memory, which is not written again), so a later lineTo() on the author's path cannot reach a
 * recorded picture. A matrix, a stroke style or a paint of the driver's own (an Affine, a Stroke, a Color or a
 * Gradient) is kept as it is; any other is asked its contract's questions here, once.
 */
final class PHPPainter implements Painter
{
    public const int FILL = 0;

    public const int STROKE = 1;

    public const int SAVE = 2;

    public const int RESTORE = 3;

    public const int TRANSFORM = 4;

    public const int CLIP = 5;

    public const int GLYPHS = 6;

    public const int IMAGE = 7;

    /** @var list<array{0: int, 1?: mixed, 2?: mixed, 3?: mixed, 4?: mixed}> */
    private array $calls = [];

    private bool $glyphs = false;

    private bool $images = false;

    public function __construct(private readonly int $maker, private readonly PHPBlocks $blocks) {}

    public function path(): PathBuilder
    {
        $path = new PHPPath();
        $path->block = $this->blocks->current;
        $path->maker = $this->maker;

        return $path;
    }

    public function fill(Outline $path, Paint $paint, FillRule $rule = FillRule::NON_ZERO): static
    {
        $this->calls[] = [
            self::FILL,
            $path->kept(),
            $paint instanceof Color || $paint instanceof Gradient ? $paint : PHPOperands::paint($paint),
            $rule,
        ];

        return $this;
    }

    public function stroke(Outline $path, Paint $paint, StrokeStyle $stroke): static
    {
        $this->calls[] = [
            self::STROKE,
            $path->kept(),
            $paint instanceof Color || $paint instanceof Gradient ? $paint : PHPOperands::paint($paint),
            $stroke instanceof Stroke ? $stroke : PHPOperands::stroke($stroke),
        ];

        return $this;
    }

    public function save(): static
    {
        $this->calls[] = [self::SAVE];

        return $this;
    }

    public function restore(): static
    {
        $this->calls[] = [self::RESTORE];

        return $this;
    }

    public function transform(Matrix $matrix): static
    {
        $this->calls[] = [self::TRANSFORM, $matrix instanceof Affine ? $matrix : PHPOperands::matrix($matrix)];

        return $this;
    }

    public function clip(Outline $path): static
    {
        $this->calls[] = [self::CLIP, $path->kept()];

        return $this;
    }

    /** A run is kept as it is handed: its memory does not change, so nothing is copied and nothing is computed. */
    public function glyphs(GlyphRun $run, Paint $paint): static
    {
        $this->glyphs = true;
        $this->calls[] = [
            self::GLYPHS,
            $run,
            $paint instanceof Color || $paint instanceof Gradient ? $paint : PHPOperands::paint($paint),
        ];

        return $this;
    }

    /** An image is kept as it is handed: its pixels do not change, so nothing is copied, converted or measured. */
    public function image(Image $image, float $opacity = 1.0, ?ImageSampling $sampling = null, ?array $part = null): static
    {
        $this->images = true;
        $this->calls[] = [self::IMAGE, $image, $opacity, $sampling, $part];

        return $this;
    }

    /** @return list<array{0: int, 1?: mixed, 2?: mixed, 3?: mixed, 4?: mixed}> */
    public function calls(): array
    {
        return $this->calls;
    }

    /** Whether glyphs() was called. */
    public function holdsGlyphs(): bool
    {
        return $this->glyphs;
    }

    /** Whether image() was called. */
    public function holdsImages(): bool
    {
        return $this->images;
    }
}
