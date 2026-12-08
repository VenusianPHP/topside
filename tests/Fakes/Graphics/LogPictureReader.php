<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\Graphics\GlyphReader;
use Surface\Contracts\Graphics\ImageReader;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Contracts\NutsAndBolts\ImageSampling;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

/**
 * A picture reader that draws nothing and writes down each call it gets: its name, then what it was given (an
 * outline as its ops, a glyph run and an image as themselves).
 */
class LogPictureReader implements PictureReader, GlyphReader, ImageReader
{
    /** @var list<array<int, mixed>> */
    public array $log = [];

    public function fill(Outline $outline, Paint $paint, FillRule $rule): void
    {
        $this->log[] = ['fill', $outline->ops(), $paint, $rule];
    }

    public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void
    {
        $this->log[] = ['stroke', $outline->ops(), $paint, $stroke];
    }

    public function save(): void
    {
        $this->log[] = ['save'];
    }

    public function restore(): void
    {
        $this->log[] = ['restore'];
    }

    public function transform(Matrix $matrix): void
    {
        $this->log[] = ['transform', $matrix];
    }

    public function clip(Outline $outline): void
    {
        $this->log[] = ['clip', $outline->ops()];
    }

    public function glyphs(GlyphRun $run, Paint $paint): void
    {
        $this->log[] = ['glyphs', $run, $paint];
    }

    public function image(Image $image, float $opacity, ?ImageSampling $sampling, ?array $part): void
    {
        $this->log[] = ['image', $image, $opacity, $sampling, $part];
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map(static fn (array $call): string => $call[0], $this->log);
    }
}
