<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\NutsAndBolts\GradientPaint;
use Surface\Contracts\NutsAndBolts\GradientSpread;

/** A gradient no recorder made, of the kind and geometry given: black to half-clear white, reflected. */
class ForeignGradient implements GradientPaint
{
    use Asked;

    public function __construct(public string $kind = 'radial', public array $geometry = [5.0, 6.0, 7.0]) {}

    public function kind(): string
    {
        $this->counted('kind');

        return $this->kind;
    }

    public function geometry(): array
    {
        $this->counted('geometry');

        return $this->geometry;
    }

    public function stops(): array
    {
        $this->counted('stops');

        return [[0.0, 0.0, 0.0, 0.0, 1.0], [1.0, 1.0, 1.0, 1.0, 0.5]];
    }

    public function spread(): GradientSpread
    {
        $this->counted('spread');

        return GradientSpread::REFLECT;
    }
}
