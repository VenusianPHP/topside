<?php

namespace Surface\Typography\Shapers;

use LetterShapedRun;
use Surface\Contracts\Typography\ShapedRun;
use Surface\NutsAndBolts\ShapedMemory;

/** A shaped run backed directly by the letters extension's LetterShapedRun memory. */
final class CShapedRun implements ShapedRun
{
    public function __construct(private readonly LetterShapedRun $native) {}

    public function from(): int
    {
        return $this->native->from();
    }

    public function to(): int
    {
        return $this->native->to();
    }

    public function count(): int
    {
        return $this->native->count();
    }

    public function memory(): ShapedMemory
    {
        return new ShapedMemory(
            count: $this->native->count(),
            glyphs: $this->native->glyphsAddress(),
            glyphStep: 4,
            clusters: $this->native->clustersAddress(),
            clusterStep: 4,
            xAdvances: $this->native->xAdvancesAddress(),
            xAdvanceStep: 4,
            yAdvances: $this->native->yAdvancesAddress(),
            yAdvanceStep: 4,
            xOffsets: $this->native->xOffsetsAddress(),
            xOffsetStep: 4,
            yOffsets: $this->native->yOffsetsAddress(),
            yOffsetStep: 4,
            unit: $this->native->unit(),
            owner: $this->native,
        );
    }
}
