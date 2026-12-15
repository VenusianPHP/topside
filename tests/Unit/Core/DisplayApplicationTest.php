<?php

use Voyager\Signals\SignalDispatcher;
use GeneralPurposeIO\Memory\MemoryManager;
use Surface\Core\Shells\DisplayShell;
use Surface\Core\Shells\WiredPanelShell;
use Surface\Core\Shells\MappedDisplayShell;
use Surface\Core\Bootstrap\LoadEventLoopBreaker;
use Surface\Core\Bootstrap\ConnectWindowingBridge;
use Surface\Core\Kernels\DisplayApplication;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Displays\DisplayException;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use Venusian\Topside\Tests\Fixtures\Displays\TestPanel;
use Venusian\Topside\Tests\Fixtures\Displays\TestScanout;
use Venusian\Topside\Tests\Fixtures\Displays\TestMemoryDriver;

/*
 * No test in this file draws on a screen: TestScanout is memory of a display's size.
 */

beforeEach(function () {
    if (!function_exists('posi_mem_alloc')) {
        $this->markTestSkipped('reads and writes memory with ext-posi');
    }

    $app = test()->app;
    $app->registerInstance('event-loop', testLoop());
    $app->registerInstance('signals', new SignalDispatcher($app));
    $app['config']['displays.mapped.driver'] = 'test';
    $app['config']['displays.mapped.device'] = 'DSI-2';

    $driver = test()->driver = new TestMemoryDriver(new TestScanout(8, 6, 32, 0x34325258));
    $memory = new MemoryManager($app);
    $memory->extend('test', fn () => $driver);
    $app->registerInstance('gpio.memory', $memory);
});

/**
 * A kernel whose run ends by the quit it posts once the loop is going.
 */
function displayKernel(?DisplayShell $shell = null): DisplayApplication
{
    $app = test()->app;
    $app->registerInstance(ApplicationShell::class, $shell ?? new MappedDisplayShell($app));

    return new class ($app) extends DisplayApplication {
        /** @var list<string> */
        public array $happened = [];

        public ?DrawingSurface $surface = null;

        public function go(): int
        {
            (new LoadEventLoopBreaker())->bootstrap($this->app);

            return $this->run();
        }

        protected function displayed(DrawingSurface $surface): void
        {
            $this->surface = $surface;
            $this->happened[] = $surface->drawable() ? 'displayed' : 'displayed too early';

            $this->app['event-loop']->at(0.02, function (): void {
                $this->happened[] = 'still running';
                $this->app['event-loop']->at(0.02, fn () => null);
                $this->app['signals']->dispatch(new QuitRequested('main'));
            });
        }
    };
}

it('hands over the display\'s surface, runs until a quit, and gives the display back', function () {
    $kernel = displayKernel();

    expect($kernel->go())->toBe(0)
        ->and($kernel->happened)->toBe(['displayed', 'still running'])
        ->and($kernel->surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($kernel->surface->host())->toBeNull()
        ->and(test()->driver->connections->has('DSI-2'))->toBeFalse()
        ->and($kernel->bootstrappers())->not->toContain(ConnectWindowingBridge::class);
});

it('keeps the loop running with nothing else on it while the display is open, and lets it end after', function () {
    $loop = test()->app['event-loop'];
    $shell = new MappedDisplayShell(test()->app);

    expect($loop->registry->hasWork())->toBeFalse();

    $shell->open();
    expect($loop->registry->hasWork())->toBeTrue();

    $shell->close();
    expect($loop->registry->hasWork())->toBeFalse()
        ->and($shell->surface())->toBeNull();
});

it('throws when there is no display to open', function (Closure $given, string $why) {
    $given(test()->app);
    $shell = new MappedDisplayShell(test()->app);

    expect(fn () => $shell->open())->toThrow(DisplayException::class, $why)
        ->and($shell->surface())->toBeNull()
        ->and(test()->app['event-loop']->registry->hasWork())->toBeFalse();
})->with([
    'none named' => [fn ($app) => $app['config']['displays.mapped.device'] = null, 'set displays.mapped.device'],
    'one that is not there' => [fn ($app) => $app['config']['displays.mapped.device'] = 'missing', 'could not be opened'],
]);

it('runs the same on a panel from the circuit catalog', function () {
    $app = test()->app;
    $panel = new TestPanel();
    $app['config']['displays.panel.circuit'] = 'round';
    $app->registerInstance('circuit', new class ($panel) {
        public function __construct(private readonly TestPanel $panel) {}

        public function conjure(string $slug, ?string $config = null): TestPanel
        {
            return $slug === 'round' ? $this->panel : throw CircuitException::notRegistered($slug);
        }
    });

    $kernel = displayKernel(new WiredPanelShell($app));

    expect($kernel->go())->toBe(0)
        ->and($kernel->happened)->toBe(['displayed', 'still running'])
        ->and($panel->switched)->toBe([true, false]);

    $app['config']['displays.panel.circuit'] = 'square';
    expect(fn () => (new WiredPanelShell($app))->open())->toThrow(DisplayException::class, 'Circuit [square] is not registered');

    $app['config']['displays.panel.circuit'] = null;
    expect(fn () => (new WiredPanelShell($app))->open())->toThrow(DisplayException::class, 'set displays.panel.circuit');
});
