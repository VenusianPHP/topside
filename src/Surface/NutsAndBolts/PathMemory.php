<?php

namespace Surface\NutsAndBolts;

/**
 * A path's segments in memory: the kinds, then the numbers. The kinds are one byte for each segment, in order, the
 * letter ops() gives it. The numbers are the segments' numbers in the same order, each a 64-bit float in the machine's
 * byte order: two for M and L, four for Q, six for C, none for Z. The addresses are plain integers. The memory does
 * not change and does not move while $owner is held; for a path still being built, that holds until a segment is added.
 */
final readonly class PathMemory
{
    public function __construct(
        public int $kinds,      // address of the kinds; 0 for a path with no segment
        public int $segments,   // how many kinds
        public int $numbers,    // address of the numbers; 0 when there are none
        public int $count,      // how many numbers
        public object $owner,   // kept so the memory outlives its reader
    ) {}
}
