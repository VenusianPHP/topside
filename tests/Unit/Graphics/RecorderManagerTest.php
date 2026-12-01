<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Recorder;
use Surface\Graphics\RecorderManager;
use Surface\Graphics\Recorders\CDrawListRecorder;
use Surface\Graphics\Recorders\PHPDrawListRecorder;

it('is registered as graphics.recorders, once', function (): void {
    expect(app('graphics.recorders'))->toBeInstanceOf(RecorderManager::class)
        ->and(app(RecorderManager::class))->toBe(app('graphics.recorders'));
});

it('merges config/graphics.php', function (): void {
    expect(config('graphics.recorder'))->toBe('auto');
});

it('makes the php driver without an extension', function (): void {
    $recorder = app('graphics.recorders')->driver('php');

    expect($recorder)->toBeInstanceOf(Recorder::class)
        ->and($recorder)->toBeInstanceOf(PHPDrawListRecorder::class)
        ->and(app('graphics.recorders')->driver('php'))->toBe($recorder);
});

it('makes the auto driver the php one when the drawlist extension is missing', function (): void {
    expect(app('graphics.recorders')->driver('auto'))->toBeInstanceOf(PHPDrawListRecorder::class);
})->skip(extension_loaded('drawlist'), 'The drawlist extension is loaded.');

it('makes the c driver, and the auto driver a c one, when the drawlist extension is loaded', function (): void {
    expect(app('graphics.recorders')->driver('c'))->toBeInstanceOf(CDrawListRecorder::class)
        ->and(app('graphics.recorders')->driver('auto'))->toBeInstanceOf(CDrawListRecorder::class);
})->skip(! extension_loaded('drawlist'), 'The drawlist extension is not loaded.');

it('refuses the c driver when the drawlist extension is missing', function (): void {
    expect(fn () => app('graphics.recorders')->driver('c'))
        ->toThrow(RuntimeException::class, 'Missing drawlist extension. Install with pie install php-io-extensions/drawlist');
})->skip(extension_loaded('drawlist'), 'The drawlist extension is loaded.');

it('reads the default driver from graphics.recorder', function (): void {
    $manager = new RecorderManager(topside(['graphics' => ['recorder' => 'php']]));

    expect($manager->getDefaultDriver())->toBe('php')
        ->and($manager->driver())->toBeInstanceOf(PHPDrawListRecorder::class);
});

it('calls the default driver through the manager', function (): void {
    topside(['graphics' => ['recorder' => 'php']]);

    expect(app('graphics.recorders')->group())->toBeInstanceOf(Surface\Contracts\Graphics\Group::class);
});

it('names a driver nothing provides', function (): void {
    expect(fn () => app('graphics.recorders')->driver('missing'))->toThrow(InvalidArgumentException::class, 'Driver [missing] not supported.');
});

it('takes a driver another package registers', function (): void {
    $manager = app('graphics.recorders');
    $manager->extend('custom', fn () => new PHPDrawListRecorder());

    expect($manager->driver('custom'))->toBeInstanceOf(Recorder::class);
});
