<?php

namespace Surface\Engines;

use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;

/** A surface of a size and scale that lends nothing: for a frame that is drawn and read with no place to show it. */
class OffscreenSurface implements DrawingSurface
{
    /** @param list<FormatSpec> $formats */
    public function __construct(
        protected readonly int $width,
        protected readonly int $height,
        protected readonly float $scale = 1.0,
        protected readonly array $formats = [],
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

    /** @return list<FormatSpec> */
    public function formats(): array
    {
        return $this->formats;
    }
}
