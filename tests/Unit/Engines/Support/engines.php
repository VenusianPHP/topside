<?php

declare(strict_types=1);

use Surface\Graphics\DrawList;
use Surface\Engines\FrameRequest;
use Surface\Engines\DrawingKernel;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\Frame;
use Venusian\Topside\Tests\Fakes\Engines\FakeFrame;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;
use Venusian\Topside\Tests\Fakes\Engines\FakeMiddleware;

/*
| Helpers for the engines tests: the fake driver and middleware registered the way an application registers its own,
| and the kernel they run in.
*/

/** Registers $engine as the driver 'fake'. */
function fakeEngine(FakeEngine $engine = new FakeEngine()): FakeEngine
{
    app('engines')->extend('fake', fn () => $engine);

    return $engine;
}

/**
 * Makes $class the middleware the container gives for it.
 *
 * @template T of FakeMiddleware
 * @param class-string<T> $class
 * @return T
 */
function fakeMiddleware(string $class, mixed ...$arguments): FakeMiddleware
{
    $middleware = new $class(...$arguments);
    app()->registerInstance($class, $middleware);

    return $middleware;
}

function kernel(): DrawingKernel
{
    return app('engines.kernel');
}

/** @param list<class-string> $accepts */
function frameRequest(?Frame $frame = null, array $accepts = []): FrameRequest
{
    return new FrameRequest($frame ?? new FakeFrame(), [], $accepts);
}

/** An empty draw list, from the recorder the manager gives. */
function drawList(): DrawList
{
    $recorder = recorder('c');

    return $recorder->list($recorder->group());
}

/** A middleware handler that throws $message before the drawing. */
function throwsBefore(string $message): Closure
{
    return static function () use ($message): FrameResponse {
        throw new RuntimeException($message);
    };
}
