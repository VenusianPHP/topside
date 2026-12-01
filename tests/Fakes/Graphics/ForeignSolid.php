<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\NutsAndBolts\SolidPaint;

/** A solid paint no recorder made. */
class ForeignSolid implements SolidPaint
{
    use Asked;

    public array $colour = [0.25, 0.5, 0.75, 1.0];

    public function components(): array
    {
        $this->counted('components');

        return $this->colour;
    }
}
