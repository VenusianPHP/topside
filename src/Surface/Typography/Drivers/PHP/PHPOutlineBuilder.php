<?php

namespace Surface\Typography\Drivers\PHP;

use FFI\CData;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\NutsAndBolts\OutlineMemory;

/**
 * Growable FFI-backed glyph outline buffer mirroring ext-letters' lt_glyph: points, tags and contour ends are written
 * directly into contiguous C memory as the OpenType reader decodes them.
 */
final class PHPOutlineBuilder
{
    private CData $xy;

    private CData $tags;

    private CData $ends;

    private int $pointCap;

    private int $contourCap;

    private int $points = 0;

    private int $contours = 0;

    public function __construct(int $pointCap = 64, int $contourCap = 8)
    {
        $this->pointCap = max(1, $pointCap);
        $this->contourCap = max(1, $contourCap);
        $this->xy = PHPMemory::owned('int32_t', $this->pointCap * 2);
        $this->tags = PHPMemory::owned('uint8_t', $this->pointCap);
        $this->ends = PHPMemory::owned('uint16_t', $this->contourCap);
    }

    public function points(): int
    {
        return $this->points;
    }

    public function contours(): int
    {
        return $this->contours;
    }

    public function x(int $index): int
    {
        return (int) $this->xy[$index * 2];
    }

    public function y(int $index): int
    {
        return (int) $this->xy[$index * 2 + 1];
    }

    public function tag(int $index): int
    {
        return (int) $this->tags[$index];
    }

    public function setXY(int $index, int $x, int $y): void
    {
        $this->xy[$index * 2] = $x;
        $this->xy[$index * 2 + 1] = $y;
    }

    public function pop(): void
    {
        if ($this->points > 0) {
            $this->points--;
        }
    }

    public function push(int $x, int $y, int $tag): void
    {
        if ($this->points >= $this->pointCap) {
            $newCap = $this->pointCap * 2;
            $newXy = PHPMemory::owned('int32_t', $newCap * 2);
            $newTags = PHPMemory::owned('uint8_t', $newCap);
            PHPMemory::copy(PHPMemory::first($newXy, 'int32_t'), PHPMemory::first($this->xy, 'int32_t'), $this->points * 8);
            PHPMemory::copy(PHPMemory::first($newTags, 'uint8_t'), PHPMemory::first($this->tags, 'uint8_t'), $this->points);
            $this->xy = $newXy;
            $this->tags = $newTags;
            $this->pointCap = $newCap;
        }
        $i = $this->points;
        $this->xy[$i * 2] = $x;
        $this->xy[$i * 2 + 1] = $y;
        $this->tags[$i] = $tag;
        $this->points = $i + 1;
    }

    public function endContour(): void
    {
        if ($this->points === 0) {
            return;
        }
        if ($this->contours >= $this->contourCap) {
            $newCap = $this->contourCap * 2;
            $newEnds = PHPMemory::owned('uint16_t', $newCap);
            PHPMemory::copy(PHPMemory::first($newEnds, 'uint16_t'), PHPMemory::first($this->ends, 'uint16_t'), $this->contours * 2);
            $this->ends = $newEnds;
            $this->contourCap = $newCap;
        }
        $this->ends[$this->contours] = $this->points - 1;
        $this->contours++;
    }

    public function memory(int $unit): OutlineMemory
    {
        if ($this->points === 0) {
            return new OutlineMemory(
                0,
                0,
                0,
                8,
                4,
                0,
                PHPOutlineTag::MASK->value,
                PHPOutlineTag::ON->value,
                PHPOutlineTag::QUADRATIC->value,
                PHPOutlineTag::CUBIC->value,
                0,
                2,
                $unit,
                FillRule::NON_ZERO,
                new PHPOwned([]),
            );
        }

        return new OutlineMemory(
            $this->points,
            $this->contours,
            PHPMemory::first($this->xy, 'int32_t'),
            8,
            4,
            PHPMemory::first($this->tags, 'uint8_t'),
            PHPOutlineTag::MASK->value,
            PHPOutlineTag::ON->value,
            PHPOutlineTag::QUADRATIC->value,
            PHPOutlineTag::CUBIC->value,
            PHPMemory::first($this->ends, 'uint16_t'),
            2,
            $unit,
            FillRule::NON_ZERO,
            new PHPOwned([$this->xy, $this->tags, $this->ends]),
        );
    }
}
