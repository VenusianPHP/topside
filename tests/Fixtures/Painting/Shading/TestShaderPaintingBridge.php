<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Surface\Contracts\Painting\Painter as PainterContract;

/**
 * A test painting library whose painters draw with shaders on a surface's handle, so they may not
 * leave the process.
 */
class TestShaderPaintingBridge extends TestPaintingBridge
{
    /** Whether its painters compute. */
    public bool $computes = false;

    public function leavesProcess(): bool
    {
        return false;
    }

    protected function factoryPainter(string $name): ?PainterContract
    {
        return $this->computes ? new TestComputingPainter($name, $this) : new TestShaderPainter($name, $this);
    }
}
