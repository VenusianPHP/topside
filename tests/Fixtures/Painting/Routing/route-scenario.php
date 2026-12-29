<?php

declare(strict_types=1);

/*
 * One routing scenario, run as a child process by the route tests: route-scenario.php <route> <scenario>.
 * It reports with WatchedScript::report().
 */

use Voyager\Config\Repository;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\Core\RenderedInstance;
use Voyager\IOPools\ResourceRegistry;
use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Painting\Testing\SceneImages;
use Surface\Painting\Testing\WatchedScript;
use Surface\Painting\Testing\PaintingScenes;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Painting\Routing\ProcessPaintingWorker;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Venusian\Topside\Tests\Fixtures\RecordingLog;
use Venusian\Topside\Tests\Fixtures\Painting\RoutingProbeBridge;
use Venusian\Topside\Tests\Fixtures\Painting\ProbeDrawerProvider;
use Voyager\Contracts\IOPools\Promise;

// The suite's own autoloader, which threads and worker processes this script starts boot from too.
$autoload = dirname(__DIR__, 3).'/autoload.php';
require $autoload;

[, $route_name, $scenario] = $argv;
$route = PaintingRoute::from($route_name);

$app = new RenderedInstance(dirname(__DIR__, 4));
// The drawer scenarios name the probe drawer's provider, as an application's config would: every other scenario names none.
$drawers = str_starts_with($scenario, 'drawer') ? ['probe' => ProbeDrawerProvider::class] : [];

$app->registerInstance('config', new Repository([
    'painting' => ['libraries' => [], 'drawers' => $drawers],
    'io-pools' => ['pool_workers' => ['threads' => ['max_workers' => 1], 'process' => ['max_workers' => 1]]],
]));
$log = new RecordingLog();
$app->registerInstance('log', $log);

if (!empty($drawers)) {
    (new PaintingServiceProvider($app))->register();
}

$registry = new ResourceRegistry();
$loop = new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend(), 5_000_000), new GuzzlePromiseEngine());
$router = new PaintingRouter($app, $loop, $autoload);
$bridge = new RoutingProbeBridge($app);

$frame = function (int $color = 0xFF << 24 | 0x336699): CommandBuffer {
    $buffer = new CommandBuffer();
    $buffer->fillRect(4.0, 4.0, 24.0, 24.0, $color);
    $buffer->fill((new PathBuilder())->rect(8.0, 8.0, 8.0, 8.0)->path(), 0xFF << 24 | 0x00FF00);
    $buffer->finish();

    return $buffer;
};

$summary = fn(PaintingFrameResult $r): array => ['ok' => $r->ok, 'dropped' => $r->dropped, 'error' => $r->error];

// A frame that hands the painter to a drawer between two filled rectangles.
$with = function (string $drawer, string $values): CommandBuffer {
    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 8.0, 8.0, 0xFF << 24 | 0x111111);
    $buffer->drawWith($drawer, $values);
    $buffer->fillRect(8.0, 8.0, 8.0, 8.0, 0xFF << 24 | 0x222222);
    $buffer->finish();

    return $buffer;
};

// What a tell() was refused with, or null when it was answered.
$refusal = function (Promise $told) use ($loop): ?string {
    return $loop->await($told->then(fn() => null, fn(Throwable $reason) => $reason::class.': '.$reason->getMessage()));
};

$result = match ($scenario) {
    'scenes' => (function () use ($router, $bridge, $loop, $route): array {
        $scenes = PaintingScenes::all(SceneImages::build(
            fn(int $bytes) => posi_mem_alloc($bytes),
            fn(int $address, string $bytes) => posi_mem_write($address, $bytes),
        ));

        $painter = $router->painter('scenes', $bridge, $route);
        $failed = [];

        foreach ($scenes as $scene) {
            if (!$painter->prepare(new SurfaceGeometry($scene->width, $scene->height))) {
                $failed[] = $scene->name.': prepare';
                continue;
            }

            $answer = $loop->await($painter->submit($scene->buffer));

            if (!is_null($scene->second_buffer) && $answer->ok) {
                $answer = $loop->await($painter->submit($scene->second_buffer, ...$scene->changed));
            }

            if (!$answer->ok) {
                $failed[] = $scene->name.': '.$answer->error;
            }
        }

        return ['scenes' => count($scenes), 'failed' => $failed];
    })(),

    'timing' => (function () use ($router, $bridge, $loop, $route, $frame, $summary): array {
        // The slow painter leaves a mark once it has painted. Off this process it first waits for
        // the gate, which opens only after submit() has returned: what had happened by then is
        // read, never timed.
        $mark = sys_get_temp_dir().'/topside-route-'.bin2hex(random_bytes(6));
        putenv("TOPSIDE_ROUTE_MARK={$mark}.painted");
        if ($route !== PaintingRoute::INLINE) {
            putenv("TOPSIDE_ROUTE_GATE={$mark}.gate");
        }

        $painter = $router->painter('slow', $bridge, $route);
        $painter->prepare(new SurfaceGeometry(32, 32));

        $promise = $painter->submit($frame());
        $painted_at_return = file_exists("{$mark}.painted");
        touch("{$mark}.gate");
        $answer = $loop->await($promise);
        $painted_at_answer = file_exists("{$mark}.painted");

        @unlink("{$mark}.painted");
        @unlink("{$mark}.gate");

        return ['painted_at_return' => $painted_at_return, 'painted_at_answer' => $painted_at_answer, 'answer' => $summary($answer)];
    })(),

    'drops' => (function () use ($router, $bridge, $loop, $route, $frame, $summary): array {
        $painter = $router->painter('slow', $bridge, $route);
        $painter->prepare(new SurfaceGeometry(32, 32));

        $promises = [$painter->submit($frame(0xFF << 24 | 0x000001)), $painter->submit($frame(0xFF << 24 | 0x000002)), $painter->submit($frame(0xFF << 24 | 0x000003))];
        $waiting = $painter->hasPendingFrame();

        return [
            'waiting_after_three' => $waiting,
            'answers' => array_map(fn($p) => $summary($loop->await($p)), $promises),
            'in_flight_after' => $painter->inFlight(),
        ];
    })(),

    'memory' => (function () use ($router, $bridge, $loop, $route, $frame): array {
        $painter = $router->painter('plain', $bridge, $route);
        $painter->prepare(new SurfaceGeometry(32, 32));
        $failed = 0;

        for ($i = 0; $i < 2000; $i++) {
            if (!$loop->await($painter->submit($frame((0xFF << 24) | $i)))->ok) {
                $failed++;
            }
        }

        return ['failed' => $failed, 'held' => $painter->worker()->heldObjects()];
    })(),

    'refused' => (function () use ($router, $bridge, $route): array {
        // Prepares the painter refuses, with no frame ever owed: each answer is a blocking request's.
        $painter = $router->painter('plain', $bridge, $route);
        $refused = 0;

        for ($i = 0; $i < 3000; $i++) {
            if (!$painter->prepare(new SurfaceGeometry(32, 32), PixelFormat::XRGB8888)) {
                $refused++;
            }
        }

        return ['refused' => $refused, 'prepared_after' => $painter->prepare(new SurfaceGeometry(32, 32))];
    })(),

    'throws' => (function () use ($router, $bridge, $loop, $route, $frame, $summary): array {
        $throws = $router->painter('throws', $bridge, $route);
        $throws->prepare(new SurfaceGeometry(32, 32));
        $thrown = $loop->await($throws->submit($frame()));

        $plain = $router->painter('plain', $bridge, $route);
        $plain->prepare(new SurfaceGeometry(32, 32));
        $after = $loop->await($plain->submit($frame()));

        return ['thrown' => $summary($thrown), 'after' => $summary($after), 'same_worker' => $throws->worker() === $plain->worker()];
    })(),

    'warns' => (function () use ($router, $bridge, $loop, $route, $frame, $summary): array {
        $painter = $router->painter('warns', $bridge, $route);
        $painter->prepare(new SurfaceGeometry(32, 32));
        $first = $loop->await($painter->submit($frame()));
        $second = $loop->await($painter->submit($frame()));

        return ['first' => $summary($first), 'second' => $summary($second)];
    })(),

    'unheld' => (function () use ($router, $bridge, $loop, $route, $frame, $summary): array {
        // The held painter waits at its gate before it makes a target, off this process. The gate
        // opens only after everything this side did meanwhile has been read: read, never timed.
        $mark = sys_get_temp_dir().'/topside-route-'.bin2hex(random_bytes(6));
        putenv("TOPSIDE_ROUTE_MARK={$mark}.prepared");
        if ($route !== PaintingRoute::INLINE) {
            putenv("TOPSIDE_ROUTE_GATE={$mark}.gate");
        }

        $painter = $router->painter('held', $bridge, $route);
        $preparing = $painter->preparing(new SurfaceGeometry(32, 32));
        $settled_at_return = $preparing->settled();
        $prepared_at_return = file_exists("{$mark}.prepared");

        // A task of this script's own, run by the loop while the prepare is still owed.
        $task_ran = $loop->await($loop->defer(fn() => true));
        $settled_after_task = $preparing->settled();

        $submitted = $painter->submit($frame());
        $frame_settled_while_held = $submitted->settled();
        $memory_while_held = !is_null($painter->memory());

        touch("{$mark}.gate");
        $prepared = $loop->await($preparing);
        $answer = $loop->await($submitted);
        $released = $loop->await($painter->releasing());

        @unlink("{$mark}.prepared");
        @unlink("{$mark}.gate");

        return [
            'settled_at_return' => $settled_at_return,
            'prepared_at_return' => $prepared_at_return,
            'task_ran' => $task_ran,
            'settled_after_task' => $settled_after_task,
            'frame_settled_while_held' => $frame_settled_while_held,
            'memory_while_held' => $memory_while_held,
            'prepared' => $prepared,
            'answer' => $summary($answer),
            'released' => $released,
            'memory_after_release' => !is_null($painter->memory()),
        ];
    })(),

    'drawer' => (function () use ($router, $bridge, $loop, $route, $with, $refusal, $summary): array {
        $painter = $router->painter('plain', $bridge, $route);
        $painter->prepare(new SurfaceGeometry(32, 32));

        $kept = $loop->await($painter->tell('probe', "\x00\xFFab"));
        $drawn = $loop->await($painter->submit($with('probe', "\x01\x02\x00")));
        $calls = json_decode($loop->await($painter->tell('probe', 'calls')));
        $unknown = $loop->await($painter->submit($with('nobody', '')));
        $thrown = $loop->await($painter->submit($with('probe', 'throw')));
        $after = $loop->await($painter->submit($with('probe', 'again')));
        $no_drawer = $refusal($painter->tell('nobody', 'x'));
        $told_throw = $refusal($painter->tell('probe', 'throw'));
        $released = $loop->await($painter->releasing());
        $journal = json_decode($loop->await($painter->tell('probe', 'journal')));

        return [
            'kept' => $kept,
            'drawn' => $summary($drawn),
            'calls' => $calls,
            'unknown' => $summary($unknown),
            'thrown' => $summary($thrown),
            'after' => $summary($after),
            'no_drawer' => $no_drawer,
            'told_throw' => $told_throw,
            'released' => $released,
            'journal' => $journal,
        ];
    })(),

    'drawer-waits' => (function () use ($router, $bridge, $loop, $route, $with, $summary): array {
        // The slow painter is held at its gate inside the frame, off this process. A drawer told
        // meanwhile is not answered until the gate is opened: read, never timed.
        $mark = sys_get_temp_dir().'/topside-route-'.bin2hex(random_bytes(6));
        if ($route !== PaintingRoute::INLINE) {
            putenv("TOPSIDE_ROUTE_GATE={$mark}.gate");
        }

        $painter = $router->painter('slow', $bridge, $route);
        $painter->prepare(new SurfaceGeometry(32, 32));

        $submitted = $painter->submit($with('probe', 'held'));
        $told = $painter->tell('probe', 'journal');
        $told_settled_at_return = $told->settled();
        $task_ran = $loop->await($loop->defer(fn() => true));
        $told_settled_after_task = $told->settled();

        touch("{$mark}.gate");
        $journal = json_decode($loop->await($told));
        $answer = $loop->await($submitted);

        @unlink("{$mark}.gate");

        return [
            'told_settled_at_return' => $told_settled_at_return,
            'task_ran' => $task_ran,
            'told_settled_after_task' => $told_settled_after_task,
            'journal' => $journal,
            'answer' => $summary($answer),
        ];
    })(),

    'lost' => (function () use ($router, $bridge, $loop, $route, $frame, $summary, $log): array {
        // A prepare is owed, held at its gate, when the worker process is killed: what it owed is
        // settled as lost, and the gate is never opened.
        $mark = sys_get_temp_dir().'/topside-route-'.bin2hex(random_bytes(6));
        putenv("TOPSIDE_ROUTE_GATE={$mark}.gate");

        $painter = $router->painter('held', $bridge, $route);
        $preparing = $painter->preparing(new SurfaceGeometry(32, 32));
        $submitted = $painter->submit($frame());

        /** @var ProcessPaintingWorker $worker */
        $worker = $painter->worker();
        posix_kill($worker->pid(), SIGKILL);

        $prepared = $loop->await($preparing);
        $answer = $loop->await($submitted);

        return [
            'prepared' => $prepared,
            'answer' => $summary($answer),
            'logged' => $log->logged('died'),
        ];
    })(),

    'killed' => (function () use ($router, $bridge, $loop, $route, $frame, $summary, $log): array {
        $painter = $router->painter('plain', $bridge, $route);
        $prepared = $painter->prepare(new SurfaceGeometry(32, 32));
        $before = $loop->await($painter->submit($frame()));

        /** @var ProcessPaintingWorker $worker */
        $worker = $painter->worker();
        $old_pid = $worker->pid();
        posix_kill($old_pid, SIGKILL);
        usleep(100_000);

        $killed = $loop->await($painter->submit($frame()));
        $prepared_again = $painter->prepare(new SurfaceGeometry(32, 32));
        $after = $loop->await($painter->submit($frame()));

        return [
            'prepared' => $prepared,
            'before' => $summary($before),
            'killed' => $summary($killed),
            'prepared_again' => $prepared_again,
            'new_process' => $worker->pid() !== $old_pid,
            'after' => $summary($after),
            'logged' => $log->logged('died'),
        ];
    })(),
};

$router->shutdown();
WatchedScript::report($result);
