<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use Surface\Contracts\Painting\Painter as PainterContract;

/**
 * A test painting library whose painters draw on a surface's native handle, so they may not leave
 * the process.
 */
class TestSurfacePaintingBridge extends TestPaintingBridge
{
    public function leavesProcess(): bool
    {
        return false;
    }

    protected function factoryPainter(string $name): ?PainterContract
    {
        return new TestSurfacePainter($name, $this);
    }
}
