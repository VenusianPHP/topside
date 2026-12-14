<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * A frozen vector path stored as a flat list of PathVerb int values and a flat list of coordinates.
 */
final readonly class Path
{
    /**
     * @param list<int> $verbs
     * @param list<float> $points
     */
    public function __construct(
        public array $verbs,
        public array $points,
    ) {}
}
