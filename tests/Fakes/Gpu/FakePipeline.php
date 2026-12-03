<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Gpu\PipelineSpec;
use Surface\Contracts\Gpu\Pipeline;

/** A pipeline the fake device made: the spec it was made for. */
class FakePipeline implements Pipeline
{
    public function __construct(public readonly PipelineSpec $spec) {}

    public function release(): void {}
}
