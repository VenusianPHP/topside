<?php

use Surface\Painting\Painting;
use Surface\Painting\PaintingBridgeRepository;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Contracts\Painting\OffersCompute;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

/*
 * Painters asked for statically, as an application asks for them: each a painter of the library
 * config.painting.default names, routed by the application's router on its event loop.
 */

beforeEach(function () {
    test()->app->registerSingleton(PaintingBridgeRepository::class, fn ($app) => new PaintingBridgeRepository($app));
    Painting::make(test()->app);
});

afterEach(fn () => Painting::close());

it('hands out one routed painter of the configured library for each name, and lets them all go at close', function () {
    $bridge = new TestPaintingBridge(test()->app);
    test()->app->registerInstance('painting-bridge:test', $bridge);
    test()->app->registerInstance('event-loop', testLoop());
    test()->app['config']['painting.default'] = 'test';

    expect(Painting::open())->toBeTrue();

    $painter = Painting::painter('hud', PaintingRoute::INLINE);

    expect($painter)->toBeInstanceOf(RoutedPainter::class)
        ->and(Painting::painter('hud'))->toBe($painter)
        ->and(Painting::painter('overlay', PaintingRoute::INLINE))->not->toBe($painter)
        ->and($painter->prepare(new SurfaceGeometry(64, 48)))->toBeTrue()
        ->and($bridge->online())->toBeTrue();

    Painting::close();

    expect($painter->memory())->toBeNull()
        ->and($bridge->online())->toBeFalse()
        ->and(test()->app->make('log')->logged('refused'))->toBeFalse();
});

it('hands out nothing, and logs nothing, when no painting library is configured', function () {
    test()->app->registerInstance('event-loop', testLoop());

    expect(Painting::open())->toBeFalse()
        ->and(Painting::painter('hud'))->toBeNull()
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('logs a configured library no package registered, and an application with no event loop', function () {
    test()->app['config']['painting.default'] = 'missing';

    expect(Painting::painter('hud'))->toBeNull()
        ->and(test()->app->make('log')->logged('painting library [missing] is named in config.painting.default, and no package registered it'))->toBeTrue();

    test()->app->registerInstance('painting-bridge:test', new TestPaintingBridge(test()->app));
    test()->app['config']['painting.default'] = 'test';

    expect(Painting::open())->toBeFalse()
        ->and(test()->app->make('log')->logged('the application has no event loop'))->toBeTrue();
});

it('says whether the configured library\'s painters compute, and makes none to find out', function () {
    $computing = new class(test()->app) extends TestPaintingBridge implements OffersCompute {};
    test()->app->registerInstance('painting-bridge:test', new TestPaintingBridge(test()->app));
    test()->app->registerInstance('painting-bridge:computing', $computing);

    expect(Painting::computes())->toBeFalse();

    test()->app['config']['painting.default'] = 'test';

    expect(Painting::computes())->toBeFalse();

    test()->app['config']['painting.default'] = 'computing';

    expect(Painting::computes())->toBeTrue()
        ->and($computing->online())->toBeFalse();
});

it('says whether a painter has where it runs to itself', function () {
    test()->app->registerInstance('painting-bridge:test', new TestPaintingBridge(test()->app));
    test()->app->registerInstance('event-loop', testLoop());
    test()->app['config']['painting.default'] = 'test';
    $first = Painting::painter('first', PaintingRoute::INLINE);

    expect($first->alone())->toBeTrue();

    $second = Painting::painter('second', PaintingRoute::INLINE);

    expect($first->alone())->toBeFalse()
        ->and($second->alone())->toBeFalse();
});
