<?php

use Surface\Pacing\Pacing;
use Surface\Pacing\TimerFrameSource;
use Surface\Pacing\FrameSourceManager;
use Surface\Pacing\PacingServiceProvider;
use Surface\Pacing\TimerFrameSourceDriver;
use Surface\Contracts\Pacing\FrameTick;
use Surface\Contracts\Pacing\FrameSource;
use Surface\Contracts\Pacing\FrameSourceDriver;
use Voyager\Signals\SignalDispatcher;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowBridgeRepository;
use Surface\Core\Shells\ActorStageShell;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use Venusian\Topside\Tests\Fixtures\Windowing\TestModeWindowBridge;

/*
 * A frame source says when to draw. No test in this file waits: the timer source is handed a clock
 * the test moves and a list the test keeps of the calls it asked for, so every tick is asked for and
 * delivered on the test's say.
 */

/**
 * A clock that only the test moves, with the calls a source asked of it.
 */
final class MovedClock
{
    public float $time = 0.0;

    /** @var list<array{0: float, 1: Closure}> when each call is due, and the call */
    public array $due = [];

    public function at(): Closure
    {
        return function (float $delay, Closure $fire): void {
            $this->due[] = [$this->time + $delay, $fire];
        };
    }

    public function now(): Closure
    {
        return fn (): float => $this->time;
    }

    /**
     * Moves the clock to a time, making every call that falls due on the way, each at its own time.
     */
    public function moveTo(float $time): void
    {
        while (true) {
            usort($this->due, fn (array $one, array $other) => $one[0] <=> $other[0]);

            if (empty($this->due) || ($this->due[0][0] > $time + 1e-9)) {
                break;
            }

            [$when, $fire] = array_shift($this->due);
            $this->time = max($this->time, $when);
            $fire();
        }

        $this->time = $time;
    }

    /**
     * Makes the earliest call late: the clock is at $time, past when the call was due, as it is made.
     */
    public function fireLateAt(float $time): void
    {
        usort($this->due, fn (array $one, array $other) => $one[0] <=> $other[0]);
        [, $fire] = array_shift($this->due);
        $this->time = $time;
        $fire();
    }
}

/**
 * @return array{0: TimerFrameSource, 1: MovedClock, 2: ArrayObject<int, FrameTick>}
 */
function timerSource(float $rate): array
{
    $clock = new MovedClock();
    $ticks = new ArrayObject();
    $source = new TimerFrameSource($rate, $clock->at(), $clock->now());

    return [$source, $clock, $ticks];
}

it('ticks at its rate, each tick numbered one more than the last', function () {
    [$source, $clock, $ticks] = timerSource(50.0);
    $source->start(fn (FrameTick $tick) => $ticks->append($tick));

    $clock->moveTo(0.1);

    expect($source->rate())->toBe(50.0)
        ->and(array_map(fn (FrameTick $tick) => $tick->number, $ticks->getArrayCopy()))->toBe([1, 2, 3, 4, 5])
        ->and(array_map(fn (FrameTick $tick) => round($tick->time, 6), $ticks->getArrayCopy()))->toBe([0.02, 0.04, 0.06, 0.08, 0.1])
        ->and(array_map(fn (FrameTick $tick) => round($tick->since, 6), $ticks->getArrayCopy()))->toBe([0.02, 0.02, 0.02, 0.02, 0.02])
        ->and($ticks[0]->shown_at)->toBeNull();
});

it('delivers a late tick once, with the interval it really had, and makes up none that were missed', function () {
    [$source, $clock, $ticks] = timerSource(50.0);
    $source->start(fn (FrameTick $tick) => $ticks->append($tick));

    // The first tick was due at 0.02 and its call is made at 0.09: three beats went by unseen.
    $clock->fireLateAt(0.09);

    expect($ticks)->toHaveCount(1)
        ->and(round($ticks[0]->since, 6))->toBe(0.09);

    // The next is one beat from now, not at the beats that were missed.
    $clock->moveTo(0.109);
    expect($ticks)->toHaveCount(1);

    $clock->moveTo(0.11);
    expect($ticks)->toHaveCount(2)
        ->and($ticks[1]->number)->toBe(2)
        ->and(round($ticks[1]->since, 6))->toBe(0.02);
});

it('keeps its own beat when a tick is a little late', function () {
    [$source, $clock, $ticks] = timerSource(50.0);
    $source->start(fn (FrameTick $tick) => $ticks->append($tick));

    // Due at 0.02, made at 0.025: the next is still due at 0.04, on the beat, not 0.045.
    $clock->fireLateAt(0.025);
    $clock->moveTo(0.04);

    expect(array_map(fn (FrameTick $tick) => round($tick->time, 6), $ticks->getArrayCopy()))->toBe([0.025, 0.04]);
});

it('under a limit of half its rate, delivers every second tick', function () {
    [$source, $clock, $ticks] = timerSource(60.0);
    $source->limit(30.0);
    $source->start(fn (FrameTick $tick) => $ticks->append($tick));

    $clock->moveTo(0.2);

    // Twelve beats in a fifth of a second, six of them delivered, a thirtieth of a second apart.
    expect($ticks)->toHaveCount(6)
        ->and(array_map(fn (FrameTick $tick) => $tick->number, $ticks->getArrayCopy()))->toBe([1, 2, 3, 4, 5, 6])
        ->and(round($ticks[1]->since, 5))->toBe(round(1 / 30, 5));

    // With the limit taken off, every beat is delivered again.
    $source->limit(null);
    $clock->moveTo(0.3);

    expect($ticks)->toHaveCount(12);
});

it('stops when it is stopped, and counts from one when it is started again', function () {
    [$source, $clock, $ticks] = timerSource(50.0);
    $source->start(fn (FrameTick $tick) => $ticks->append($tick));
    $clock->moveTo(0.04);
    $source->stop();
    $clock->moveTo(0.2);

    expect($ticks)->toHaveCount(2);

    $source->start(fn (FrameTick $tick) => $ticks->append($tick));
    $clock->moveTo(0.22);

    expect($ticks)->toHaveCount(3)
        ->and($ticks[2]->number)->toBe(1);
});

it('ticks at the refresh rate of the window\'s display where that is known, and sixty a second where it is not', function () {
    $clock = new MovedClock();
    $driver = new TimerFrameSourceDriver($clock->at(), $clock->now(), fn (?string $window): float => ($window === 'main') ? 120.0 : 0.0);

    expect($driver)->toBeInstanceOf(FrameSourceDriver::class)
        ->and($driver->source('main')->rate())->toBe(120.0)
        ->and($driver->source('tools')->rate())->toBe(60.0)
        ->and($driver->source()->rate())->toBe(60.0);
});

it('hands out no frame source until config names a driver', function () {
    (new PacingServiceProvider(test()->app))->register();
    test()->app->registerInstance('event-loop', testLoop());

    expect(test()->app->get(FrameSourceManager::class)->getDefaultDriver())->toBeNull()
        ->and(Pacing::source())->toBeNull();
});

it('hands out the timer source when config names it, the same one each time, with the limit config gives', function () {
    test()->app['config']['pacing.default'] = 'timer';
    test()->app['config']['pacing.limit'] = '30';
    (new PacingServiceProvider(test()->app))->register();
    test()->app->registerInstance('event-loop', testLoop());

    $source = Pacing::source();

    expect($source)->toBeInstanceOf(FrameSource::class)
        ->and($source->rate())->toBe(60.0)
        ->and(Pacing::source())->toBe($source)
        ->and(Pacing::source('tools'))->not->toBe($source);

    Pacing::close();

    expect(Pacing::source())->not->toBe($source);
});

it('hands out none, and logs why, when config names a driver no package added', function () {
    test()->app['config']['pacing.default'] = 'display';
    (new PacingServiceProvider(test()->app))->register();

    expect(Pacing::source())->toBeNull()
        ->and(test()->app->make('log')->logged('no package added a frame source driver of that name'))->toBeTrue();
});

it('reads its rate from the display the application\'s window is on, through the shell and its windowing library', function () {
    $app = test()->app;
    WindowingEngine::make($app);
    $app->registerSingleton(WindowBridgeRepository::class, fn () => new WindowBridgeRepository($app));
    $app->registerInstance('window-bridge:test', new TestModeWindowBridge($app));
    $app->registerInstance('event-loop', testLoop());
    $app->registerInstance('signals', new SignalDispatcher($app));
    $app['config']['window-stages.default'] = 'test';
    $app['config']['main.presentation.starting_resolution'] = ['800', '600'];
    $app['config']['pacing.default'] = 'timer';
    (new PacingServiceProvider($app))->register();

    $shell = new ActorStageShell($app);
    $app->registerInstance(ApplicationShell::class, $shell);
    $shell->open();

    $display = $app['window-bridge:test']->displayOf($app['window-bridge:test']->window('main'));

    // The window the shell opened is on a display that reports a refresh rate; a window the
    // application never opened has none to read, and asking makes no window.
    expect($display->refresh)->toBeGreaterThan(0.0)
        ->and(Pacing::source('main')->rate())->toBe($display->refresh)
        ->and(Pacing::source('never-opened')->rate())->toBe(60.0)
        ->and($app['window-bridge:test']->opened('never-opened'))->toBeNull();

    Pacing::close();
});

