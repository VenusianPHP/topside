<?php

namespace Surface\Engines;

use WeakMap;
use ReflectionException;
use Surface\Contracts\Engines\Frame;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\EngineCapability;
use Surface\Contracts\Engines\DrawingMiddleware;

/**
 * The names drawing middleware is known by, what runs in every pipeline, and the making of pipelines.
 *
 * A package names its middleware with alias() and, when its own config says so, adds it to every pipeline with
 * push(). Nothing runs until a pipeline is made.
 */
class DrawingKernel
{
    /** @var array<string, class-string<DrawingMiddleware>> */
    protected array $aliases = [];

    /** @var list<string> aliases or class names, in the order they were pushed */
    protected array $pushed = [];

    /**
     * For each frame, the draw that touched it last and whether it holds its last draw, shared by every pipeline and
     * gone with the frame.
     *
     * @var WeakMap<Frame, array{object, bool}>
     */
    protected WeakMap $marks;

    /** @var array<string, array<string, true>> for each engine's name, what it was never handed that it has had mail for, shared by every pipeline */
    protected array $mailed = [];

    public function __construct(protected readonly FrameworkCore $app)
    {
        $this->marks = new WeakMap();
    }

    /**
     * @param class-string<DrawingMiddleware> $class
     *
     * @throws EngineException When $class is not a DrawingMiddleware.
     */
    public function alias(string $name, string $class): void
    {
        if (! is_subclass_of($class, DrawingMiddleware::class)) {
            throw EngineException::notMiddleware($class);
        }

        $this->aliases[$name] = $class;
    }

    /**
     * Runs $middleware in every pipeline made from now on.
     *
     * @throws EngineException When $middleware is neither a known alias nor a DrawingMiddleware class.
     */
    public function push(string $middleware): void
    {
        $this->resolve($middleware);
        $this->pushed[] = $middleware;
    }

    /**
     * A pipeline to the engine named $engine, running what was pushed, then config('engines.middleware'), then
     * $middleware.
     *
     * @param list<string> $middleware aliases or class names
     *
     * @throws EngineException When a middleware is refused.
     * @throws ReflectionException
     */
    public function pipeline(?string $engine = null, array $middleware = []): FramePipeline
    {
        /** @var EngineManager $engines */
        $engines = $this->app->make('engines');
        $name = $engine ?? $engines->getDefaultDriver();

        return new FramePipeline(
            $this->app,
            $engines->driver($name),
            $this->resolve(...),
            $this->marks,
            $this->first(...),
            $name,
            [...$this->pushed, ...config('engines.middleware', []), ...$middleware],
        );
    }

    /** Whether the engine named $engine has not yet had mail for $capability; from now on it has. */
    protected function first(string $engine, EngineCapability $capability): bool
    {
        if (isset($this->mailed[$engine][$capability->value])) {
            return false;
        }
        $this->mailed[$engine][$capability->value] = true;

        return true;
    }

    /**
     * @return class-string<DrawingMiddleware>
     *
     * @throws EngineException When $name is neither a known alias nor a DrawingMiddleware class.
     */
    protected function resolve(string $name): string
    {
        $class = $this->aliases[$name] ?? $name;
        if (! is_subclass_of($class, DrawingMiddleware::class)) {
            throw EngineException::notMiddleware($name);
        }

        return $class;
    }
}
