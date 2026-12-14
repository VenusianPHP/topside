<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use Surface\Contracts\Painting\Painter as PainterContract;

class RoutingProbeBridge extends TestPaintingBridge
{
    protected function factoryPainter(string $name): ?PainterContract
    {
        return new RoutingProbePainter($name, $this);
    }
}
