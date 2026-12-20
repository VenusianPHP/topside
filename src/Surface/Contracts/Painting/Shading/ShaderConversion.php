<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * One shading language a compiler turns into another in one go.
 */
final readonly class ShaderConversion
{
    public function __construct(
        public string $from,
        public string $to,
    ) {}
}
