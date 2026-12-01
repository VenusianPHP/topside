<?php

namespace Surface\Graphics\Drivers\C;

use DrawPath;
use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\NutsAndBolts\PathMemory;

/**
 * The c driver's path: the store's own, which the store builds, reads and hands to a reader, counted here as a
 * PathBuilder. It carries the number of the recorder that made it, which the copy the store keeps of it has too.
 */
final class CPath extends DrawPath implements PathBuilder
{
    /** The number of the recorder whose path() made this one; 0 for one no recorder made. */
    public int $maker = 0;

    /** A recorded copy's memory, made the first time it is asked for: a recorded copy does not change. */
    private ?PathMemory $memory = null;

    /** The store's two blocks; the path is the owner, as the store keeps them for as long as the path lives. */
    public function memory(): PathMemory
    {
        if ($this->memory !== null) {
            return $this->memory;
        }
        $memory = new PathMemory($this->kindsAddress(), $this->kindCount(), $this->numbersAddress(), $this->numberCount(), $this);
        if ($this->recorded()) {
            $this->memory = $memory;
        }

        return $memory;
    }

    /** The store asks this when a segment is added to a copy it keeps: run for a refusal alone. */
    protected function refuseChange(): never
    {
        throw GraphicsException::recordedPath();
    }
}
