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

it('is what a toolkit that says nothing of appearances cannot do', function () {
    $api = new class extends ToolkitAPI {
        public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}

        public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void {}

        public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void {}

        public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void {}

        public function endTransition(TKPrimitive $primitive, bool $appeared): void {}
    };

    expect($api->applyAppearance(new FakeHybridWindow('main', new TestWindowBridge(test()->app)), Appearance::LIGHT))->toBeFalse();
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
