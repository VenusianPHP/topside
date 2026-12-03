<?php

namespace Surface\Contracts\Engines;

use Surface\NutsAndBolts\FormatSpec;

/** What is drawn on: a case that holds the place, in each form its owner can hand over. */
interface DrawingSurface
{
    /** @return array{int, int} In pixels. */
    public function size(): array;

    /** How many pixels one drawing unit covers. */
    public function scale(): float;

    /** @return list<class-string> The forms the place is lent in, most wanted first; empty when the engine is to draw into a place of its own. */
    public function lends(): array;

    /** @throws EngineException When the place is not lent in that form. */
    public function lend(string $form): object;

    /** @return list<FormatSpec> The formats a frame of the engine's own is wanted in, most wanted first; empty when any will do. Read when the engine takes none of the forms the surface lends. */
    public function formats(): array;
}
