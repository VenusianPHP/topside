<?php

use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Painting\PaintingBridgeRepository;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

it('manages online/offline state, caches painters by name, and refuses offline while a painter holds a target', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $log = test()->app->make('log');

    expect($bridge->online())->toBeFalse()
        ->and($bridge->leavesMainThread())->toBeTrue();

    // Unavailable library refuses bringOnline() and logs
    $bridge->available = false;
    expect($bridge->bringOnline())->toBeFalse()
        ->and($bridge->online())->toBeFalse()
        ->and($log->logged('not available'))->toBeTrue();

    $bridge->available = true;
    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->online())->toBeTrue();

    // Painter is made once per name
    $first = $bridge->painter('hud');
    $second = $bridge->painter('hud');
    $other = $bridge->painter('overlay');

    expect($first)->toBe($second)
        ->and($first)->not->toBe($other);

    // Going offline is refused while a painter holds a target
    $first->prepare(new SurfaceGeometry(64, 64));
    expect($bridge->takeOffline())->toBeFalse()
        ->and($bridge->online())->toBeTrue()
        ->and($log->logged('holds a target'))->toBeTrue();

    // Once released, going offline succeeds
    $first->release();
    expect($bridge->takeOffline())->toBeTrue()
        ->and($bridge->online())->toBeFalse();
});

it('resolves named and default bridges through PaintingBridgeRepository', function () {
    $bridge = new TestPaintingBridge(test()->app);
    test()->app->registerInstance('painting-bridge:test', $bridge);
    test()->app['config']['painting.default'] = 'test';

    $repo = new PaintingBridgeRepository(test()->app);

    expect($repo->bridge('test'))->toBe($bridge)
        ->and($repo->bridge())->toBe($bridge)
        ->and($repo->bridge('missing'))->toBeNull();
});
