<?php

use Voyager\Config\Repository;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\Core\RenderedInstance;
use Voyager\IOPools\ResourceRegistry;
use Surface\Painting\Testing\WatchedScript;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Venusian\Topside\Tests\Fixtures\RecordingLog;
use Venusian\Topside\Tests\Fixtures\Fonts\TestFontFinder;
use Venusian\Topside\Tests\Fixtures\Fonts\TestFontLoader;
use Venusian\Topside\Tests\Fixtures\Images\TestImageBridge;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

pest()
    ->beforeEach(fn() => before())
    ->afterEach(fn() => after())
    ->in('Unit', 'Feature');

/**
 * Each test gets an application of its own, with topside's configuration and a log that keeps what it
 * is told.
 */
function before(): void
{
    $app = new RenderedInstance(dirname(__DIR__));
    $app->registerInstance('config', new Repository([
        'displays' => require dirname(__DIR__).'/config/displays.php',
        'fonts' => require dirname(__DIR__).'/config/fonts.php',
        'images' => require dirname(__DIR__).'/config/images.php',
        'input' => require dirname(__DIR__).'/config/input.php',
        'media' => require dirname(__DIR__).'/config/media.php',
        'muxing' => require dirname(__DIR__).'/config/muxing.php',
        'painting' => require dirname(__DIR__).'/config/painting.php',
        'windowing' => require dirname(__DIR__).'/config/windowing.php',
        'ui-toolkits' => require dirname(__DIR__).'/config/ui-toolkits.php',
        'window-stages' => require dirname(__DIR__).'/config/window-stages.php',
        'main' => ['presentation' => require dirname(__DIR__).'/config/presentation.php'],
    ]));
    // A test starts with no menu bar: one that wants a bar sets its own.
    $app['config']['ui-toolkits.menus.default'] = null;
    $app->registerInstance('log', new RecordingLog());

    test()->app = $app;
}

/**
 * A library is online for the whole process, so the test library is taken offline after every test.
 */
function after(): void
{
    (new TestWindowBridge(test()->app))->reset();
    (new TestPaintingBridge(test()->app))->reset();
    (new TestImageBridge(test()->app))->reset();
    (new TestFontFinder(test()->app))->reset();
    (new TestFontLoader(test()->app))->reset();
}

/**
 * The autoloader a painting thread, a worker process or a child script of a test starts from.
 */
function testAutoload(): string
{
    return __DIR__.'/autoload.php';
}

/**
 * A loop of its own for a test that waits on frames.
 */
function testLoop(): EventLoop
{
    $registry = new ResourceRegistry();

    return new EventLoop(
        $registry,
        new LoopWaiter($registry, new StreamSelectWaiterBackend(), 5_000_000),
        new GuzzlePromiseEngine(),
    );
}

/**
 * Runs one routing scenario in a child process, so a hang fails this test and not the suite.
 *
 * @return array<string, mixed>
 */
function routeScenario(string $route, string $scenario): array
{
    $run = WatchedScript::run(
        __DIR__.'/Fixtures/Painting/Routing/route-scenario.php',
        [$route, $scenario],
        20.0,
    );

    expect($run['timed_out'])->toBeFalse("The {$scenario} scenario on the {$route} route hung.")
        ->and($run['result'])->not->toBeNull("The {$scenario} scenario on the {$route} route reported nothing:\n".$run['output']);

    return $run['result'];
}
