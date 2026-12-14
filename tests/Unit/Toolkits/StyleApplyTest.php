<?php

use Surface\NutsAndBolts\Color;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TKTransition;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

function makeStyleWindow(string $name, TestWindowBridge $bridge): MixedFunctionWindow
{
    return new FakeHybridWindow($name, $bridge);
}

it('passes new and previous Style to ToolkitAPI::applyStyle() and skips equal styles', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeStyleWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $root = $kit->column('root');
    $label = $root->label('title', 'Hello');

    $s1 = Style::empty()->withFill(Fill::HORIZONTAL)->withColor(Color::hex('#FFFFFF'));
    $label->setStyle($s1);
    $label->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withColor(Color::hex('#FFFFFF')));

    $s2 = $s1->withColor(Color::hex('#FF453A'));
    $label->setStyle($s2);

    $calls = $toolkitBridge->api()->appliedStyles;
    expect($calls)->toHaveCount(2)
        ->and($calls[0]['before']->equals(Style::empty()))->toBeTrue()
        ->and($calls[0]['style']->equals($s1))->toBeTrue()
        ->and($calls[1]['before']->equals($s1))->toBeTrue()
        ->and($calls[1]['style']->equals($s2))->toBeTrue();

    $window->close();
});

it('begins transitions on setVisible() and ends them in Kit::settle() after duration elapses', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeStyleWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $root = $kit->column('root');
    $label = $root->label('banner', 'Notice');

    $label->setStyle(
        Style::empty()
            ->withAppear(new Transition(TKTransition::FADE, 0.0))
            ->withDisappear(new Transition(TKTransition::SLIDE_DOWN, 0.0)),
    );

    $label->setVisible(false);
    expect($toolkitBridge->api()->begunTransitions)->toHaveCount(1)
        ->and($toolkitBridge->api()->begunTransitions[0]['appearing'])->toBeFalse()
        ->and($toolkitBridge->api()->endedTransitions)->toHaveCount(0);

    $kit->settle();
    expect($toolkitBridge->api()->endedTransitions)->toHaveCount(1)
        ->and($toolkitBridge->api()->endedTransitions[0]['appeared'])->toBeFalse()
        ->and($label->native()->visible)->toBeFalse();

    $label->setVisible(true);
    expect($toolkitBridge->api()->begunTransitions)->toHaveCount(2)
        ->and($toolkitBridge->api()->begunTransitions[1]['appearing'])->toBeTrue();

    $kit->settle();
    expect($toolkitBridge->api()->endedTransitions)->toHaveCount(2)
        ->and($toolkitBridge->api()->endedTransitions[1]['appeared'])->toBeTrue()
        ->and($label->native()->visible)->toBeTrue();

    $window->close();
});
