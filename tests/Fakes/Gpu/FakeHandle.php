<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Contracts\Gpu\Shader;
use Surface\Contracts\Gpu\Sampler;

/** A sampler or shader the fake device made: it holds nothing. */
class FakeHandle implements Sampler, Shader
{
    public function release(): void {}
}
