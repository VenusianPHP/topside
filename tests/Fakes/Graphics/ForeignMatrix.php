<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\NutsAndBolts\Matrix;

/** A matrix no recorder made, whose numbers can be changed after it is recorded. */
class ForeignMatrix implements Matrix
{
    use Asked;

    public function __construct(public array $components) {}

    public function toArray(): array
    {
        $this->counted('toArray');

        return $this->components;
    }
}
