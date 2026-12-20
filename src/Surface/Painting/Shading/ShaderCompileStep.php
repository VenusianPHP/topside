<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\ShaderCompiler;
use Surface\Contracts\Painting\Shading\ShaderConversion;

/**
 * One conversion of one named compiler, as a step of a route between two shading languages.
 */
final readonly class ShaderCompileStep
{
    public function __construct(
        public string $driver,
        public ShaderCompiler $compiler,
        public ShaderConversion $conversion,
    ) {}
}
