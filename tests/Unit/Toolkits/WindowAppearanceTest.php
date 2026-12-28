<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Core\Shells\ToolkitShell;
use Surface\Windowing\WindowingEngine;
use Surface\Windowing\WindowBridgeRepository;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Toolkits\ToolkitWindowFactory;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;
use Surface\Contracts\Toolkits\Mail\Windows\WindowAppearanceChanged;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/*
 * No test in this file opens a window on screen: every library here is a fake.
 */

/**
 * @return array{Kit, Kit, TestToolkitBridge} the Kits of two windows of one toolkit
 */
function appearanceKits(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);

    return [
        $toolkit->kit(new FakeHybridWindow('main', $windowBridge)),
        $toolkit->kit(new FakeHybridWindow('tools', $windowBridge)),
        $toolkit,
    ];
}

/**
 * Opens a toolkit shell's primary window on the fakes, with what config gives it, and hands it over open.
 *
 * @param Closure(TestToolkitBridge, TestWindowBridge): void $opened
 */
function appearanceShell(mixed $configured, Closure $opened): void
{
    $app = test()->app;
    $windowBridge = new class($app) extends TestWindowBridge implements ToolkitWindowFactory {};
    $toolkit = new TestToolkitBridge($app);

    WindowingEngine::make($app);
    $app->registerSingleton(WindowBridgeRepository::class, fn () => new WindowBridgeRepository($app));
    $app->registerInstance('window-bridge:test', $windowBridge);
    $app->registerInstance('toolkit-bridge:test', $toolkit);
    $app->registerInstance('event-loop', testLoop());
    $app['config']['ui-toolkits.default'] = 'test';
    $app['config']['ui-toolkits.window.appearance'] = $configured;

    $shell = new ToolkitShell($app);

    try {
        $shell->open();
        $opened($toolkit, $windowBridge);
    } finally {
        $shell->close();
    }
}

it('gives one window an appearance, and leaves the other windows alone', function () {
    [$main, $tools, $toolkit] = appearanceKits();

    expect($main->appearance())->toBe(Appearance::SYSTEM);

    $main->setAppearance(Appearance::LIGHT);

    expect($main->appearance())->toBe(Appearance::LIGHT)
        ->and($tools->appearance())->toBe(Appearance::SYSTEM)
        ->and($toolkit->api()->appearances)->toBe([['main', Appearance::LIGHT]])
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('changes at run time, back to the system\'s too, and asks nothing for the one a window has', function () {
    [$main, , $toolkit] = appearanceKits();
    $view = new class extends Component {
        public function render(): Element
        {
            return Label::make('A view');
        }
    };
    $view->mountedIn(new Mount(kit: $main));

    $view->window()->setAppearance(Appearance::SYSTEM);
    $view->window()->setAppearance(Appearance::DARK);
    $view->window()->setAppearance(Appearance::DARK);
    $view->window()->setAppearance(Appearance::SYSTEM);

    expect($toolkit->api()->appearances)->toBe([['main', Appearance::DARK], ['main', Appearance::SYSTEM]])
        ->and($main->appearance())->toBe(Appearance::SYSTEM);
});

it('says once that a toolkit cannot, and carries on with the window as it is', function () {
    [$main, $tools, $toolkit] = appearanceKits();
    $toolkit->api()->hasAppearances = false;

    $main->setAppearance(Appearance::LIGHT)->setAppearance(Appearance::DARK);
    $tools->setAppearance(Appearance::LIGHT);

    expect($main->appearance())->toBe(Appearance::SYSTEM)
        ->and($tools->appearance())->toBe(Appearance::SYSTEM)
        ->and(test()->app->make('log')->warnings)->toHaveCount(1)
        ->and(test()->app->make('log')->logged('appearance'))->toBeTrue();
});

/**
 * @return list<array{string, Appearance}> what was said of windows drawn as something else, since last asked
 */
function appearanceMail(TestToolkitBridge $toolkit): array
{
    return array_map(
        static fn (WindowAppearanceChanged $mail): array => [$mail->window, $mail->shown],
        array_values(array_filter($toolkit->mailbox()->drain(), static fn (object $mail): bool => $mail instanceof WindowAppearanceChanged)),
    );
}

it('says what a window is drawn as, and when that changes with the system', function () {
    [$main, $tools, $toolkit] = appearanceKits();
    $toolkit->api()->setSystem(Appearance::DARK);

    expect($main->shownAppearance())->toBe(Appearance::DARK)
        ->and($main->appearance())->toBe(Appearance::SYSTEM)
        ->and(appearanceMail($toolkit))->toBe([['main', Appearance::DARK], ['tools', Appearance::DARK]]);

    $tools->setAppearance(Appearance::LIGHT);
    expect(appearanceMail($toolkit))->toBe([['tools', Appearance::LIGHT]]);

    // Only the window that follows the system changes with it.
    $toolkit->api()->setSystem(Appearance::LIGHT);
    expect(appearanceMail($toolkit))->toBe([['main', Appearance::LIGHT]])
        ->and($tools->shownAppearance())->toBe(Appearance::LIGHT);
});

it('says nothing of a window given what it is drawn as already', function () {
    [$main, , $toolkit] = appearanceKits();
    $toolkit->api()->setSystem(Appearance::DARK);
    appearanceMail($toolkit);

    $main->setAppearance(Appearance::DARK);

    expect(appearanceMail($toolkit))->toBe([]);
});

it('goes by what a window was given where the toolkit cannot tell, and takes the system for light', function () {
    [$main, , $toolkit] = appearanceKits();
    expect($main->shownAppearance())->toBe(Appearance::LIGHT);

    $main->setAppearance(Appearance::DARK);

    expect($main->shownAppearance())->toBe(Appearance::DARK)
        ->and(appearanceMail($toolkit))->toBe([['main', Appearance::DARK]]);
});

it('stops watching a window that closes', function () {
    [$main, , $toolkit] = appearanceKits();
    $main->window()->close();
    $toolkit->api()->setSystem(Appearance::DARK);

    expect(array_keys($toolkit->api()->appearanceWatches))->toBe(['tools'])
        ->and(appearanceMail($toolkit))->toBe([['tools', Appearance::DARK]]);
});

it('brings a window forward, and says once that a toolkit cannot', function () {
    [$main, $tools, $toolkit] = appearanceKits();
    $tools->bringForward();

    expect($toolkit->api()->broughtForward)->toBe(['tools'])
        ->and(test()->app->make('log')->warnings)->toBe([]);

    $toolkit->api()->bringsForward = false;
    $main->bringForward()->bringForward();

    expect(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('is what a toolkit that says nothing of appearances cannot do', function () {
    $api = new class extends ToolkitAPI {
        public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}

        public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}

        public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void {}

        public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void {}

        public function endTransition(TKPrimitive $primitive, bool $appeared): void {}
    };

    $window = new FakeHybridWindow('main', new TestWindowBridge(test()->app));
    $api->watchAppearance($window, fn () => null);

    expect($api->applyAppearance($window, Appearance::LIGHT))->toBeFalse()
        ->and($api->shownAppearance($window))->toBeNull()
        ->and($api->bringForward($window))->toBeFalse();
});

it('does nothing for a window that has closed', function () {
    [$main, , $toolkit] = appearanceKits();
    $main->window()->close();

    $main->setAppearance(Appearance::LIGHT);

    expect($toolkit->api()->appearances)->toBe([])
        ->and($main->appearance())->toBe(Appearance::SYSTEM);
});

it('opens the primary window with the appearance config gives', function (mixed $configured, array $asked) {
    appearanceShell($configured, function (TestToolkitBridge $toolkit, TestWindowBridge $windows) use ($asked): void {
        expect($windows->window('main')->status())->toBe(ProvisioningStatus::HYBRID)
            ->and($toolkit->api()->appearances)->toBe($asked)
            ->and(test()->app->make('log')->logged('appearance'))->toBeFalse();
    });
})->with([
    'none named' => [null, []],
    'system' => ['system', []],
    'light' => ['light', [['main', Appearance::LIGHT]]],
    'dark, as the case' => [Appearance::DARK, [['main', Appearance::DARK]]],
]);

it('refuses a name that is no appearance before it opens the window', function () {
    expect(fn () => appearanceShell('sepia', fn () => null))
        ->toThrow(ToolkitException::class, 'config.ui-toolkits.window.appearance is [sepia]; it is one of system, light, dark.')
        ->and(test()->app['window-bridge:test']->window('main')->made)->toBe(0);
});
