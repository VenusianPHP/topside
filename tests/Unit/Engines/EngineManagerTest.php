<?php

declare(strict_types=1);

use Surface\Engines\EngineManager;
use Surface\Contracts\Engines\Engine;
use Surface\Contracts\Engines\EngineException;
use Venusian\Topside\Tests\Fakes\Engines\FakeEngine;

function namedEngine(): Engine
{
    return new FakeEngine();
}

it('is registered as engines, once', function (): void {
    expect(app('engines'))->toBeInstanceOf(EngineManager::class)
        ->and(app(EngineManager::class))->toBe(app('engines'));
});

it('names no engine of its own', function (): void {
    expect(config('engines.default'))->toBeNull();
});

it('refuses with no engine named, and lists the registered ones', function (): void {
    $manager = new EngineManager(app());
    $manager->extend('first', fn () => namedEngine());
    $manager->extend('second', fn () => namedEngine());

    expect(fn () => $manager->driver())
        ->toThrow(EngineException::class, 'No engine is named in engines.default. Registered: first, second.');
});

it('gives a registered engine by name, the same one each time', function (): void {
    $manager = new EngineManager(app());
    $manager->extend('first', fn () => namedEngine());

    expect($manager->driver('first'))->toBeInstanceOf(Engine::class)
        ->and($manager->driver('first'))->toBe($manager->driver('first'));
});

it('gives the engine config names', function (): void {
    config(['engines.default' => 'first']);
    $manager = new EngineManager(app());
    $manager->extend('first', fn () => namedEngine());

    expect($manager->driver())->toBe($manager->driver('first'));
});
