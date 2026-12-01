<?php

namespace Surface\Engines;

use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;

/** A surface of a size and scale that lends nothing: for a frame that is drawn and read with no place to show it. */
class OffscreenSurface implements DrawingSurface
{
    public function __construct(
        protected readonly int $width,
        protected readonly int $height,
        protected readonly float $scale = 1.0,
    ) {}

    /** @return array{int, int} */
    public function size(): array
    {
        return [$this->width, $this->height];
    }

    public function scale(): float
    {
        return $this->scale;
    }

    /** @return list<class-string> */
    public function lends(): array
    {
        return [];
    }

    public function lend(string $form): object
    {
        throw EngineException::notLent($form, []);
    }
}
