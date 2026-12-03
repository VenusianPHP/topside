<?php

namespace Surface\Windows;

use Closure;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Windows\WindowException;

/**
 * What a staged window hands an engine: its size in pixels, its scale and the formats it shows, as they were when the
 * surface was asked for, and the forms its place is lent in. The place itself is asked of the window at each lend.
 */
class WindowSurface implements DrawingSurface
{
    /**
     * @param list<FormatSpec> $formats
     * @param list<class-string> $lends
     * @param Closure(class-string): object $place the window's own lend
     */
    public function __construct(
        protected readonly int $width,
        protected readonly int $height,
        protected readonly float $scale,
        protected readonly array $formats,
        protected readonly array $lends,
        protected readonly Closure $place,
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
        return $this->lends;
    }

    /**
     * @param class-string $form
     * @throws EngineException When the place is not lent in that form.
     * @throws WindowException Once the window is closed.
     */
    public function lend(string $form): object
    {
        if (! in_array($form, $this->lends, true)) {
            throw EngineException::notLent($form, $this->lends);
        }

        return ($this->place)($form);
    }

    /** @return list<FormatSpec> */
    public function formats(): array
    {
        return $this->formats;
    }
}
