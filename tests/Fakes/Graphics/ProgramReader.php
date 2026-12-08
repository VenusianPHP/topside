<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\GlyphReader;
use Surface\Contracts\Graphics\ImageReader;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\GradientPaint;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Contracts\NutsAndBolts\ImageSampling;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\SolidPaint;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

/**
 * Reads a whole program, tree and pictures, as an engine does, and writes down only what each operand answers to
 * its contract. Two programs that log the same are the same program, whatever kept them.
 */
class ProgramReader implements SceneReader, PictureReader, GlyphReader, ImageReader
{
    /** @var list<list<mixed>> */
    public array $log = [];

    public function enter(Group $group): void
    {
        $this->log[] = ['enter', $group->transform()?->toArray(), $group->clip()?->ops(), $group->opacity()];
    }

    public function leave(Group $group): void
    {
        $this->log[] = ['leave'];
    }

    public function picture(Picture $picture): void
    {
        $this->log[] = ['picture'];
        $picture->replay($this);
    }

    public function fill(Outline $outline, Paint $paint, FillRule $rule): void
    {
        $this->log[] = ['fill', $outline->ops(), $outline->bounds(), $this->paint($paint), $rule->value];
    }

    public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void
    {
        $this->log[] = ['stroke', $outline->ops(), $outline->bounds(), $this->paint($paint), [
            $stroke->width(), $stroke->cap()->value, $stroke->join()->value, $stroke->miterLimit(),
            $stroke->dashes(), $stroke->dashOffset(), $stroke->reach(),
        ]];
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
        $this->log[] = ['transform', $matrix->toArray()];
    }

    public function clip(Outline $outline): void
    {
        $this->log[] = ['clip', $outline->ops(), $outline->bounds()];
    }

    /** A run as its contract answers it: its source, its size, its count and its ink box. */
    public function glyphs(GlyphRun $run, Paint $paint): void
    {
        $this->log[] = ['glyphs', $run->source()->key(), $run->size(), $run->count(), $run->box(), $this->paint($paint)];
    }

    public function image(Image $image, float $opacity, ?ImageSampling $sampling, ?array $part): void
    {
        $this->log[] = ['image', $image->size(), $opacity, $sampling?->value, $part];
    }

    /** @return list<mixed> */
    private function paint(Paint $paint): array
    {
        return match (true) {
            $paint instanceof SolidPaint => ['solid', $paint->components()],
            $paint instanceof GradientPaint => [$paint->kind(), $paint->geometry(), $paint->stops(), $paint->spread()->value],
        };
    }
}
