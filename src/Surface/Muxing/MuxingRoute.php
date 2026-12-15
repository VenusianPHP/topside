<?php

namespace Surface\Muxing;

/**
 * The conversions, in order, that take one pixel format to another.
 */
final readonly class MuxingRoute
{
    /**
     * @param non-empty-list<MuxingStep> $steps
     */
    public function __construct(
        public array $steps,
    ) {}
}
