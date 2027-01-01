<?php

use Voyager\Signals\SignalDispatcher;
use Surface\Drawing\PixelSurface;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowBridgeRepository;
use Surface\Core\Shells\ActorStageShell;
use Surface\Core\Bootstrap\LoadStageSignals;
use Surface\Core\Kernels\WindowStageApplication;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\Exceptions\WindowingException;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Voyager\Contracts\NutsAndBolts\ApplicationShell;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/*
 * No test in this file opens a window on screen. TestWindow and TestWindowBridge call no windowing
 * library: stage() only counts and changes state, and measure() and back() answer from fixed values.
 */

beforeEach(function () {
    $app = test()->app;

    WindowingEngine::make($app);
    $app->registerSingleton(WindowBridgeRepository::class, fn () => new WindowBridgeRepository($app));
    $app->registerInstance('window-bridge:test', new TestWindowBridge($app));
    $app->registerInstance('event-loop', testLoop());
    $app->registerInstance('signals', new SignalDispatcher($app));

    $app['config']['window-stages.default'] = 'test';
    $app['config']['main.title'] = 'A staged application';
    $app['config']['main.presentation.starting_resolution'] = ['800', '600'];
});

function stagedWindow(): TestWindow
{
    return test()->app['window-bridge:test']->window('main');
}

it('hands the window a pixel surface before it stages it, with the settings config gives', function () {
    test()->app['config']['window-stages.window.bordered'] = false;

    $shell = new ActorStageShell(test()->app);

    expect($shell->surface())->toBeNull();

    $shell->open();

    $window = stagedWindow();
    $surface = $shell->surface();

    expect($window->status())->toBe(ProvisioningStatus::STAGED)
        ->and($window->made)->toBe(1)
        ->and($surface)->toBeInstanceOf(PixelSurface::class)
        ->and($window->drawingSurface())->toBe($surface)
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->host())->toBe($window)
        ->and($window->options->title)->toBe('A staged application')
        ->and([$window->options->width, $window->options->height])->toBe([800, 600])
        ->and($window->options->bordered)->toBeFalse()
        ->and($window->options->resizable)->toBeTrue();

    $shell->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBeNull()
        ->and($surface->host())->toBeNull()
        ->and($shell->surface())->toBeNull()
        ->and(test()->app['window-bridge:test']->online())->toBeFalse();
});

it('closes the window on a close request and says it closed', function () {
    $closed = [];
    test()->app['signals']->listen(WindowClosed::class, function (WindowClosed $mail) use (&$closed): void {
        $closed[] = $mail->window;
    });

    $shell = new ActorStageShell(test()->app);
    $shell->open();
    $window = stagedWindow();

    $window->closeRequested();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($closed)->toBe(['main']);

    $shell->close();
});

it('throws when the window does not stage, and leaves it with no surface', function () {
    test()->app['config']['main.presentation.starting_resolution'] = [0, 600];

    $shell = new ActorStageShell(test()->app);

    expect(fn () => $shell->open())->toThrow(WindowingException::class, 'Window [main] could not be staged.')
        ->and(stagedWindow()->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and(stagedWindow()->drawingSurface())->toBeNull()
        ->and($shell->surface())->toBeNull();

    $shell->close();
});

it('stages the surface a shell of another kind makes', function () {
    $shell = new class (test()->app) extends ActorStageShell {
        protected function makeSurface(): DrawingSurface
        {
            return new Surface\Drawing\ShaderSurface('vulkan');
        }
    };
    $shell->open();

    expect($shell->surface())->toBeInstanceOf(Surface\Drawing\ShaderSurface::class)
        ->and(stagedWindow()->drawingSurface())->toBe($shell->surface())
        ->and($shell->surface()->status())->toBe(AttachmentStatus::ATTACHED);

    $shell->close();
});

it('requests a quit when the staged window closes, unless quit_on_close is off', function () {
    (new LoadStageSignals())->bootstrap(test()->app);

    $quits = [];
    test()->app['signals']->listen(QuitRequested::class, function (QuitRequested $quit) use (&$quits): void {
        $quits[] = $quit->window;
    });

    // Another window closing is not the application ending.
    test()->app['signals']->dispatch(new WindowClosed('tools'));
    expect($quits)->toBe([]);

    test()->app['signals']->dispatch(new WindowClosed('main'));
    expect($quits)->toBe(['main']);

    test()->app['config']['window-stages.window.quit_on_close'] = false;
    test()->app['signals']->dispatch(new WindowClosed('main'));
    expect($quits)->toBe(['main']);
});

it('hands its surface to whoever asks, once it can be drawn on and not after it is closed', function () {
    $shell = new ActorStageShell(test()->app);
    $bridge = test()->app['window-bridge:test'];
    $given = [];
    $give = function (DrawingSurface $surface) use (&$given): void {
        $given[] = $surface;
    };

    // There is nothing to wait for before it is open.
    $shell->whenDrawable($give);
    $shell->open();
    $surface = $shell->surface();
    $shell->whenDrawable($give);
    $bridge->commit();
    $bridge->commit();

    expect($given)->toBe([$surface]);

    $shell->whenDrawable($give);
    expect($given)->toBe([$surface, $surface]);

    $shell->close();
    $shell->whenDrawable($give);
    expect($given)->toHaveCount(2);
});

/**
 * A staged kernel that records each surface handed to staged(), with its activate() and its release
 * of the window callable from the test.
 */
function stageKernel(): WindowStageApplication
{
    $app = test()->app;
    $app->registerSingleton(ApplicationShell::class, fn () => new ActorStageShell($app));

    return new class ($app) extends WindowStageApplication {
        /** @var list<DrawingSurface> */
        public array $handed = [];

        public function runActivate(): void
        {
            $this->activate();
        }

        public function runRelease(): void
        {
            $this->releaseVisualOutputs();
        }

        protected function staged(DrawingSurface $surface): void
        {
            $this->handed[] = $surface;
        }
    };
}

it('opens the staged shell and hands the application the attached surface', function () {
    $app = test()->app;
    $kernel = stageKernel();

    expect($kernel->bootstrappers())->toContain(LoadStageSignals::class)
        ->and($kernel->bootstrappers())->not->toContain(Surface\Core\Bootstrap\LoadSignals::class)
        ->and($kernel->bootstrappers())->not->toContain(Surface\Core\Bootstrap\LoadNavigationService::class);

    $kernel->runActivate();

    expect($kernel->handed)->toHaveCount(1)
        ->and($kernel->handed[0])->toBe(stagedWindow()->drawingSurface())
        ->and($kernel->handed[0]->status())->toBe(AttachmentStatus::ATTACHED)
        ->and(stagedWindow()->status())->toBe(ProvisioningStatus::STAGED);

    $kernel->runRelease();

    expect(stagedWindow()->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($app['window-bridge:test']->online())->toBeFalse();
});

it('waits to hand the surface over until the library reports a size for the window', function () {
    $app = test()->app;
    $bridge = $app['window-bridge:test'];
    $kernel = stageKernel();

    // The library knows no size for the window as it makes it, as GTK does until the window is mapped.
    $bridge->window('main')->measured = new Surface\Contracts\Drawing\SurfaceGeometry(0, 0, 2.0);
    $kernel->runActivate();
    $surface = stagedWindow()->drawingSurface();

    expect($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->drawable())->toBeFalse()
        ->and($kernel->handed)->toBe([]);

    $bridge->commit();
    expect($kernel->handed)->toBe([]);

    // The library reports the size on a later turn: the surface is handed over after that turn, once.
    stagedWindow()->measured = new Surface\Contracts\Drawing\SurfaceGeometry(1280, 960, 2.0);
    $bridge->commit();
    $bridge->commit();

    expect($kernel->handed)->toHaveCount(1)
        ->and($kernel->handed[0])->toBe($surface)
        ->and($surface->drawable())->toBeTrue();

    $kernel->runRelease();
});

it('hands nothing over when the window is let go before the library reports its size', function () {
    $app = test()->app;
    $bridge = $app['window-bridge:test'];
    $kernel = stageKernel();

    $bridge->window('main')->measured = new Surface\Contracts\Drawing\SurfaceGeometry(0, 0, 2.0);
    $kernel->runActivate();
    $kernel->runRelease();

    $bridge->bringOnline();
    $bridge->commit();

    expect($kernel->handed)->toBe([]);

    $bridge->takeOffline();
});
