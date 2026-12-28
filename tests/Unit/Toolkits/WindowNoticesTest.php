<?php

use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocused;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocusLost;
use Surface\Contracts\Toolkits\Mail\Windows\WindowMoved;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

it('posts WindowFocused, WindowFocusLost, and coalesced WindowResized mail through Kit', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);

    $kit->setTitle('Stargazer');
    expect($window->title())->toBe('Stargazer');

    $window->simulateFocus(true);
    $window->simulateResize(800, 600);
    $window->simulateResize(1024, 768);
    $window->simulateFocus(false);

    $mail = $toolkitBridge->mailbox()->drain();
    $types = array_map(static fn(object $m): string => $m::class, $mail);

    expect($types)->toBe([
        WindowFocused::class,
        WindowResized::class,
        WindowFocusLost::class,
    ]);
    /** @var WindowResized $resized */
    $resized = $mail[1];
    expect([$resized->width, $resized->height])->toBe([1024, 768]);

    $window->close();
});

it('keeps the new sizes of two windows apart', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $windows = array_map(fn (string $name) => new FakeHybridWindow($name, $windowBridge), ['main', 'tools']);
    array_map($toolkitBridge->kit(...), $windows);

    $windows[0]->simulateResize(800, 600);
    $windows[1]->simulateResize(300, 200);

    expect(array_map(static fn (WindowResized $resized): array => [$resized->window, $resized->width], $toolkitBridge->mailbox()->drain()))
        ->toBe([['main', 800], ['tools', 300]]);

    array_map(static fn (FakeHybridWindow $window) => $window->close(), $windows);
});

it('closes automatically on close request unless confirmClose() is enabled', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);

    $auto = new FakeHybridWindow('auto', $windowBridge);
    $toolkitBridge->kit($auto);
    $auto->simulateCloseRequest();

    $mail = $toolkitBridge->mailbox()->drain();
    expect($auto->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($mail[0])->toBeInstanceOf(WindowCloseRequested::class)
        ->and($mail[1])->toBeInstanceOf(WindowClosed::class);

    $guarded = new FakeHybridWindow('guarded', $windowBridge);
    $kit = $toolkitBridge->kit($guarded)->confirmClose();
    $guarded->simulateCloseRequest();

    $mail2 = $toolkitBridge->mailbox()->drain();
    expect($guarded->status())->toBe(ProvisioningStatus::HYBRID)
        ->and($mail2)->toHaveCount(1)
        ->and($mail2[0])->toBeInstanceOf(WindowCloseRequested::class);

    $guarded->close();
    expect($guarded->status())->toBe(ProvisioningStatus::UNPROVISIONED);
});

it('closes a window with no Kit attached when closeRequested fires', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $window = new FakeHybridWindow('bare', $windowBridge);

    $window->simulateCloseRequest();
    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
});

it('posts where a window was moved to, the last place alone', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $toolkitBridge->kit($window);

    $window->simulateMove(-300, 10);
    $window->simulateMove(-280, 12);
    expect($toolkitBridge->mailbox()->drain())->toEqual([new WindowMoved('main', -280, 12)]);

    $window->close();
});

it('hands on how the system writes dates, and nothing from a toolkit that does not say', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    expect($kit->datePattern('yMMMdjm'))->toBeNull();

    $toolkitBridge->api()->datePatterns = ['yMMMdjm' => 'd MMM y, HH:mm'];
    expect($kit->datePattern('yMMMdjm'))->toBe('d MMM y, HH:mm');

    $window->close();
});
