<?php

namespace Surface\Painting\Routing;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Painting\ReadiesSurfaces;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Keeps a pool of painting workers per route and library, as many as Voyager's io-pools settings
 * allow (4 when unset, as Voyager's own pools), and pins each new RoutedPainter to the worker with
 * the fewest painters for its lifetime. Frames are answered on the loop given.
 */
class PaintingRouter
{
    /** @var array<string, list<PaintingWorker>> */
    private array $workers = [];

    /** @var array<string, RoutedPainter> */
    private array $painters = [];

    public function __construct(
        private readonly FrameworkCore $app,
        private readonly LoopInterface $loop,
        private readonly string $autoload_path,
    ) {}

    public function painter(
        string $name,
        PaintingBridge $bridge,
        ?PaintingRoute $force_route = null,
    ): RoutedPainter {
        if (isset($this->painters[$name])) {
            return $this->painters[$name];
        }

        $route = PaintingRouteSelector::select($bridge, $force_route);
        $worker = $this->selectWorker($route, $bridge);

        return $this->painters[$name] = new RoutedPainter($name, $worker, $this->loop, ($bridge instanceof ReadiesSurfaces) ? $bridge : null);
    }

    public function shutdown(): void
    {
        foreach ($this->workers as $pool) {
            foreach ($pool as $worker) {
                $worker->shutdown();
            }
        }

        $this->workers = [];
        $this->painters = [];
    }

    private function selectWorker(PaintingRoute $route, PaintingBridge $bridge): PaintingWorker
    {
        $key = $route->value.':'.$bridge::class;
        $max = $this->maxWorkers($route);

        if (!isset($this->workers[$key])) {
            $this->workers[$key] = [];
        }

        if (count($this->workers[$key]) < $max) {
            $worker = $this->createWorker($route, $bridge);
            $this->workers[$key][] = $worker;

            return $worker;
        }

        $best = $this->workers[$key][0];

        foreach ($this->workers[$key] as $candidate) {
            if ($candidate->painterCount() < $best->painterCount()) {
                $best = $candidate;
            }
        }

        return $best;
    }

    private function createWorker(PaintingRoute $route, PaintingBridge $bridge): PaintingWorker
    {
        return match ($route) {
            PaintingRoute::THREAD => new ThreadPaintingWorker($bridge::class, $this->autoload_path, $this->app, $this->loop),
            PaintingRoute::PROCESS => new ProcessPaintingWorker($bridge::class, $this->autoload_path, $this->app, $this->loop),
            PaintingRoute::INLINE => new InlinePaintingWorker($bridge, $this->loop),
        };
    }

    private function maxWorkers(PaintingRoute $route): int
    {
        if ($route === PaintingRoute::INLINE) {
            return 1;
        }

        $config_key = $route === PaintingRoute::THREAD
            ? 'io-pools.pool_workers.threads.max_workers'
            : 'io-pools.pool_workers.process.max_workers';

        $configured = $this->app->has('config') ? ($this->app['config'][$config_key] ?? null) : null;

        return max(1, (int) ($configured ?? 4));
    }
}
