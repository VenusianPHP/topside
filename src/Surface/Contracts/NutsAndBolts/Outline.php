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

    /**
     * The rectangle the path is, when it is one closed axis-aligned rectangle: M, three or four L and an optional Z, in
     * either winding, a fourth L returning to the M's point, every edge with a length.
     *
     * @return array{float, float, float, float}|null min x, min y, max x, max y; null for any other path
     */
    public function rect(): ?array;

    /** Where the path's segments are, laid out as PathMemory says. */
    public function memory(): PathMemory;
}
