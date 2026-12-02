<?php

declare(strict_types=1);

use Surface\Windows\Windows;
use Surface\Windows\WindowManager;
use Surface\Contracts\Windows\WindowException;
use Surface\Windows\EventLoop\StagerPoller;
use Venusian\Topside\Tests\Fakes\FakeLoop;
use Venusian\Topside\Tests\Fakes\Windows\FakeStager;

it('is registered as windows, once', function (): void {
    expect(app('windows'))->toBeInstanceOf(WindowManager::class)
        ->and(app(WindowManager::class))->toBe(app('windows'));
});

it('names no stager of its own', function (): void {
    expect(config('windows.default'))->toBeNull();
});

it('refuses with no stager named, and lists the registered ones', function (): void {
    Windows::extend('first', fn () => new FakeStager());
    Windows::extend('second', fn () => new FakeStager());

    expect(fn () => Windows::stager())
        ->toThrow(WindowException::class, 'No stager is named in windows.default. Registered: first, second.')
        ->and(fn () => Windows::open('Any', 10, 10))
        ->toThrow(WindowException::class, 'No stager is named in windows.default. Registered: first, second.');
});

it('refuses with no stager named and none registered', function (): void {
    expect(fn () => Windows::stager())
        ->toThrow(WindowException::class, 'No stager is named in windows.default. Registered: none.');
});

it('gives a registered stager by name, the same one each time', function (): void {
    Windows::extend('first', fn () => new FakeStager());

    expect(Windows::stager('first'))->toBeInstanceOf(FakeStager::class)
        ->and(Windows::stager('first'))->toBe(Windows::stager('first'));
});

it('gives the stager config names', function (): void {
    config(['windows.default' => 'first']);
    Windows::extend('first', fn () => new FakeStager());

    expect(Windows::stager())->toBe(Windows::stager('first'));
});

it('joins a stager it makes while the application runs to the event loop, as a poller', function (): void {
    app()->registerInstance('event-loop', $loop = new FakeLoop());
    app()->markApplicationRunning();
    Windows::extend('first', fn () => new FakeStager());

    $stager = Windows::stager('first');
    $loop->resources[WindowManager::pollerName('first')]->tick();

    expect($loop->resources)->toHaveKey('windows.poller.first')
        ->and($loop->resources['windows.poller.first'])->toBeInstanceOf(StagerPoller::class)
        ->and($loop->crowned)->toBeNull()
        ->and($stager->pumps)->toBe(1);
});

it('joins no loop while the application is not running', function (): void {
    app()->registerInstance('event-loop', $loop = new FakeLoop());
    Windows::extend('first', fn () => new FakeStager());

    Windows::stager('first');

    expect($loop->resources)->toBe([]);
});

it('joins the stagers made before the loop when the loop is made', function (): void {
    Windows::extend('first', fn () => new FakeStager());
    $stager = Windows::stager('first');
    app()->markApplicationRunning();
    app()->registerSingleton('event-loop', fn () => new FakeLoop());

    $loop = app('event-loop');
    $loop->resources['windows.poller.first']->tick();

    expect($stager->pumps)->toBe(1);
});
