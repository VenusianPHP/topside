<?php

namespace Surface\Contracts\NutsAndBolts;

/** How a path is stroked, as it is read. */
interface StrokeStyle
{
    public function width(): float;

    public function cap(): StrokeCap;

    public function join(): StrokeJoin;

    public function miterLimit(): float;

    /** @return list<float> The lengths of the dashes and gaps, in turn, along the path; empty for a solid line. */
    public function dashes(): array;

    public function dashOffset(): float;

    /** How far past an outline's box the stroke may draw. */
    public function reach(): float;
}
