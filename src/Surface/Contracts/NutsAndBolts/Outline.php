<?php

namespace Surface\Contracts\NutsAndBolts;

use Surface\NutsAndBolts\PathMemory;

/** A path as it is read. */
interface Outline
{
    /** @return list<array> ['M', x, y], ['L', x, y], ['Q', cx, cy, x, y], ['C', c1x, c1y, c2x, c2y, x, y], ['Z'] */
    public function ops(): array;

    /** @return array{float, float, float, float}|null min x, min y, max x, max y of every point and control point */
    public function bounds(): ?array;

    /** Where the path's segments are, laid out as PathMemory says. */
    public function memory(): PathMemory;
}
