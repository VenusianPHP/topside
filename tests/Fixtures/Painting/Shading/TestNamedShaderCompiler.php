<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Surface\Contracts\Painting\Shading\NamesItsBuild;

/**
 * A shader compiler that names its build, so what it compiles may be kept on disk.
 */
class TestNamedShaderCompiler extends TestShaderCompiler implements NamesItsBuild
{
    public string $build = '1.0';

    public function build(): string
    {
        return $this->build;
    }
}
