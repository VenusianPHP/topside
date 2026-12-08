<?php

namespace Surface\Graphics\Drivers\C;

use DrawListException;
use DrawRecording;
use Surface\Contracts\Graphics\GraphicsException;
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

/**
 * The c driver's painter for one picture: it holds the store's recording and each call goes straight into it. An
 * outline is a path of this recorder's, any other refused; the store keeps it as it is then. Another operand is the
 * one already made for that value, or one made here. It takes no call once its picture is recorded, and refuses a
 * picture whose save() and restore() do not pair.
 */
final class CPainter implements Painter
{
    /** Whether the picture is recorded: the painter takes nothing after that. */
    private bool $closed = false;

    private int $saves = 0;

    private int $restores = 0;

    /** Whether a restore() came with no save() open before it. */
    private bool $unopened = false;

    public function __construct(
        public readonly DrawRecording $recording,
        private readonly COperands $operands,
        private readonly int $maker,
    ) {}

    /**
     * That every save() has its restore() and every restore() its save() before it: its recorder asks when it makes
     * the picture.
     *
     * @throws GraphicsException When they do not pair.
     */
    public function finish(): void
    {
        if ($this->unopened) {
            throw new GraphicsException("A picture's restore() needs a save() before it in the same picture: {$this->saves} save(), {$this->restores} restore().");
        }
        if ($this->saves !== $this->restores) {
            throw new GraphicsException("A picture's save() and restore() calls pair: {$this->saves} save(), {$this->restores} restore().");
        }
    }

    /** Takes no more calls: its recorder calls it when the picture is recorded or the drawing threw. */
    public function close(): void
    {
        $this->closed = true;
    }

    public function path(): PathBuilder
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        $path = new CPath();
        $path->maker = $this->maker;

        return $path;
    }

    public function fill(Outline $path, Paint $paint, FillRule $rule = FillRule::NON_ZERO): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        if (! $path instanceof CPath || $path->maker !== $this->maker) {
            throw GraphicsException::foreignOutline();
        }
        $this->recording->fill(
            $path,
            $paint instanceof CSolidPaint || $paint instanceof CGradientPaint ? $paint : ($this->operands->paints[$paint] ?? $this->operands->paint($paint)),
            $rule === FillRule::NON_ZERO ? DRAW_FILL_NON_ZERO : DRAW_FILL_EVEN_ODD,
        );

        return $this;
    }

    public function stroke(Outline $path, Paint $paint, StrokeStyle $stroke): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        if (! $path instanceof CPath || $path->maker !== $this->maker) {
            throw GraphicsException::foreignOutline();
        }
        $this->recording->stroke(
            $path,
            $paint instanceof CSolidPaint || $paint instanceof CGradientPaint ? $paint : ($this->operands->paints[$paint] ?? $this->operands->paint($paint)),
            $stroke instanceof CStrokeStyle ? $stroke : ($this->operands->styles[$stroke] ?? $this->operands->stroke($stroke)),
        );

        return $this;
    }

    public function save(): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        $this->saves++;
        $this->recording->save();

        return $this;
    }

    public function restore(): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        if (++$this->restores > $this->saves) {
            $this->unopened = true;
        }
        $this->recording->restore();

        return $this;
    }

    public function transform(Matrix $matrix): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        $this->recording->transform($matrix instanceof CMatrix ? $matrix : ($this->operands->matrices[$matrix] ?? $this->operands->matrix($matrix)));

        return $this;
    }

    public function clip(Outline $path): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        if (! $path instanceof CPath || $path->maker !== $this->maker) {
            throw GraphicsException::foreignOutline();
        }
        $this->recording->clip($path);

        return $this;
    }

    public function glyphs(GlyphRun $run, Paint $paint): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        $this->recording->glyphs(
            $run instanceof CGlyphRun ? $run : new CGlyphRun($run),
            $paint instanceof CSolidPaint || $paint instanceof CGradientPaint ? $paint : ($this->operands->paints[$paint] ?? $this->operands->paint($paint)),
        );

        return $this;
    }

    /** @throws GraphicsException When the opacity is not finite or not 0 to 1, or the part not four ints inside the image. */
    public function image(Image $image, float $opacity = 1.0, ?ImageSampling $sampling = null, ?array $part = null): static
    {
        if ($this->closed) {
            $this->refuseClosed();
        }
        try {
            $this->recording->image(
                $image instanceof CImage ? $image : new CImage($image),
                $opacity,
                match ($sampling) {
                    null => null,
                    ImageSampling::SMOOTH => DRAW_SAMPLING_SMOOTH,
                    ImageSampling::NEAREST => DRAW_SAMPLING_NEAREST,
                },
                $part,
            );
        } catch (DrawListException $e) {
            throw CRefusals::of($e);
        }

        return $this;
    }

    /** @throws GraphicsException Always: the picture is recorded. */
    private function refuseClosed(): never
    {
        throw new GraphicsException('A picture takes no more calls once it is recorded.');
    }
}
