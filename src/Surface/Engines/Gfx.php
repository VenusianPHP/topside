<?php

namespace Surface\Engines;

use ReflectionException;

class Gfx
{
    /**
     * @throws ReflectionException
     */
    public static function engine(?string $name = null): RenderingEngineAdapter
    {
        /** @var EngineManager $mgr */
        $mgr = app('engines');
        return $mgr->driver($name);
    }

    /**
     * @param list<string> $middleware aliases or class names, added to what every pipeline runs
     *
     * @throws ReflectionException
     */
    public static function pipeline(?string $engine = null, array $middleware = []): FramePipeline
    {
        /** @var DrawingKernel $kernel */
        $kernel = app('engines.kernel');
        return $kernel->pipeline($engine, $middleware);
    }
}
