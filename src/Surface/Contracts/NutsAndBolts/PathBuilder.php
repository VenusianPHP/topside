<?php

namespace Surface\Contracts\NutsAndBolts;

/**
 * A path as it is built: subpaths of straight lines and quadratic and cubic Bézier curves. A subpath starts with
 * moveTo(); lineTo(), quadTo() and cubicTo() extend it; close() joins its end to its start, and a segment after
 * close() starts a new subpath at that start.
 */
interface PathBuilder extends Outline
{
    public function moveTo(float $x, float $y): static;

    public function lineTo(float $x, float $y): static;

    public function quadTo(float $cx, float $cy, float $x, float $y): static;

    public function cubicTo(float $c1x, float $c1y, float $c2x, float $c2y, float $x, float $y): static;

    public function close(): static;
}
