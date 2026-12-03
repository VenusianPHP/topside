<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

use Surface\Contracts\NutsAndBolts\Outline;
use Surface\NutsAndBolts\PathMemory;

/** An outline no recorder made, whose answers can be changed after it is recorded. */
class ForeignOutline implements Outline
{
    use Asked;

    public function __construct(public array $segments, public ?array $box, public ?array $rectangle = null) {}

    public function ops(): array
    {
        $this->counted('ops');

        return $this->segments;
    }

    public function memory(): PathMemory
    {
        $this->counted('memory');

        return new PathMemory(0, 0, 0, 0, $this);
    }

    public function bounds(): ?array
    {
        $this->counted('bounds');

        return $this->box;
    }

    public function rect(): ?array
    {
        $this->counted('rect');

        return $this->rectangle;
    }
}
