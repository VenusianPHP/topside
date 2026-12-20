<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use Surface\Contracts\Painting\Painter as PainterContract;

/**
 * The bridge of a painting library that sets text, as a package registers it under its name.
 */
class TestTextPaintingBridge extends TestPaintingBridge
{
    protected function factoryPainter(string $name): ?PainterContract
    {
        return new TestTextPainter($name, $this);
    }
}
