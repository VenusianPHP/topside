<?php

use Voyager\Signals\SignalDispatcher;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowBridgeRepository;
use Surface\Core\Shells\ActorStageShell;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Surface\Contracts\Toolkits\Mail\Windows\WindowModeChanged;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestModeWindow;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestModeWindowBridge;

/*
 * A window's mode: windowed, borderless over a display, or the library's full screen. No test in
 * this file opens a window on screen: the test windows call no windowing library. They keep what
 * they are asked, and report the mode the test says their library is in.
 */

/**
 * A stage shell over a test library, which can change a window's mode or cannot.
 */
function modeShell(bool $changes_mode = true): ActorStageShell
{
    $app = test()->app;

    WindowingEngine::make($app);
    $app->registerSingleton(WindowBridgeRepository::class, fn () => new WindowBridgeRepository($app));
    $app->registerInstance('window-bridge:test', $changes_mode ? new TestModeWindowBridge($app) : new TestWindowBridge($app));
    $app->registerInstance('event-loop', testLoop());
    $app->registerInstance('signals', new SignalDispatcher($app));
    $app['config']['window-stages.default'] = 'test';
    $app['config']['main.presentation.starting_resolution'] = ['800', '600'];

    return new ActorStageShell($app);
}

function modeWindow(): TestWindow
{
    return test()->app['window-bridge:test']->window('main');
}

function modeWarnings(): string
{
    return implode("\n", array_column(test()->app->make('log')->warnings, 'message'));
}

it('opens a window windowed and asks nothing of it when no mode is configured', function () {
    modeShell()->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();

    expect($window->asked)->toBe([])
        ->and($window->mode())->toBe(WindowMode::WINDOWED)
        ->and(modeWarnings())->toBe('');
});

it('stages the window as it always did, then asks it for the mode config names', function () {
    $shell = modeShell();
    test()->app['config']['window-stages.window.mode'] = 'full-screen';
    $shell->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();

    // The window was created with the options it always was: no library is asked to create one in a mode.
    expect([$window->options->width, $window->options->height, $window->options->bordered])->toBe([800, 600, true])
        ->and($window->asked)->toBe([[WindowMode::FULL_SCREEN, null]])
        // Asked is not reported: the window is windowed until its library says otherwise.
        ->and($window->mode())->toBe(WindowMode::WINDOWED);
});

it('asks for the mode on the display config names, by its id or by its name', function (string $named, string $id) {
    $shell = modeShell();
    test()->app['config']['window-stages.window.mode'] = 'borderless';
    test()->app['config']['window-stages.window.display'] = $named;
    $shell->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();

    expect($window->asked[0][0])->toBe(WindowMode::BORDERLESS)
        ->and($window->asked[0][1]?->id)->toBe($id);
})->with([
    'its id' => ['side', 'side'],
    'its name' => ['Studio', 'side'],
]);

it('asks for the mode on the window\'s own display, and logs it, when config names a display there is not', function () {
    $shell = modeShell();
    test()->app['config']['window-stages.window.mode'] = 'borderless';
    test()->app['config']['window-stages.window.display'] = 'projector';
    $shell->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();

    expect($window->asked)->toBe([[WindowMode::BORDERLESS, null]])
        ->and(modeWarnings())->toContain('no display has the id or the name [projector]');
});

it('leaves a window windowed, and logs why, when its library cannot change a window\'s mode', function () {
    $shell = modeShell(changes_mode: false);
    test()->app['config']['window-stages.window.mode'] = 'full-screen';
    $shell->open();

    expect(modeWindow())->not->toBeInstanceOf(ChangesWindowMode::class)
        ->and(modeWindow()->mode())->toBe(WindowMode::WINDOWED)
        ->and(modeWarnings())->toContain('Window [main] stays windowed: its library cannot take a window to [full-screen].');
});

it('opens a window windowed, and logs it, when config names something that is no mode', function () {
    $shell = modeShell();
    test()->app['config']['window-stages.window.mode'] = 'cinema';
    $shell->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();

    expect($window->asked)->toBe([])
        ->and(modeWarnings())->toContain('[cinema] is not a window mode. The modes are windowed, borderless, full-screen.');
});

it('says a change of mode once the library reports it, as a notice and as mail, whoever made it', function () {
    $shell = modeShell();
    $shell->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();
    $noticed = [];
    $mailed = [];
    $window->onModeChanged(function (WindowMode $mode) use (&$noticed): void {
        $noticed[] = $mode;
    });
    test()->app['signals']->listen(WindowModeChanged::class, function (WindowModeChanged $mail) use (&$mailed): void {
        $mailed[] = [$mail->window, $mail->mode];
    });

    $window->setMode(WindowMode::FULL_SCREEN);
    $window->refresh();

    // Asked, and the library has not said it happened: nothing is said yet.
    expect($noticed)->toBe([]);

    $window->reported = WindowMode::FULL_SCREEN;
    $window->refresh();
    $window->refresh();

    expect($noticed)->toBe([WindowMode::FULL_SCREEN])
        ->and($mailed)->toBe([['main', WindowMode::FULL_SCREEN]])
        ->and($window->mode())->toBe(WindowMode::FULL_SCREEN);

    // A person leaves full screen with the window's own button: nothing here asked for it.
    $window->reported = WindowMode::WINDOWED;
    $window->refresh();

    expect($noticed)->toBe([WindowMode::FULL_SCREEN, WindowMode::WINDOWED])
        ->and($mailed)->toBe([['main', WindowMode::FULL_SCREEN], ['main', WindowMode::WINDOWED]]);
});

it('resizes a windowed window from code, and refuses in another mode', function () {
    modeShell()->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();

    expect($window->resize(640, 400))->toBeTrue();

    $window->reported = WindowMode::BORDERLESS;
    $window->refresh();

    expect($window->resize(320, 200))->toBeFalse()
        ->and($window->resized)->toBe([[640, 400]]);
});

it('is windowed again once it is closed and staged again', function () {
    $shell = modeShell();
    $shell->open();

    /** @var TestModeWindow $window */
    $window = modeWindow();
    $window->reported = WindowMode::FULL_SCREEN;
    $window->refresh();
    $window->reported = null;
    $shell->close();

    expect($window->mode())->toBe(WindowMode::WINDOWED);
});
