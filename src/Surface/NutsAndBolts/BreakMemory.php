<?php

namespace Surface\NutsAndBolts;

/**
 * Where a text's break points are written: one byte for each byte of the text, at $address, $length bytes long.
 * The typesetter makes it with breakMemory() and owns the memory through $owner for as long as this value is held.
 */
readonly class BreakMemory
{
    public function __construct(
        public int $address,
        public int $length,      // bytes of the text, and of the memory
        public object $owner,    // kept so the memory outlives its reader
    ) {}
}
