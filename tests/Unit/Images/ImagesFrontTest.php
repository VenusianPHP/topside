<?php

use Surface\Images\Images;
use Surface\Images\ImageBridgeRepository;
use Surface\Images\Testing\ImageFixtures;
use Surface\Contracts\Images\ImageStatus;
use Venusian\Topside\Tests\Fixtures\Images\TestImageBridge;

/*
 * Images asked for statically, as an application asks for them: each decoded once by the library
 * config.images.default names.
 */

beforeEach(function () {
    test()->app->registerSingleton(ImageBridgeRepository::class, fn ($app) => new ImageBridgeRepository($app));
    Images::make(test()->app);
});

afterEach(fn () => Images::close());

it('decodes each path once with the configured library, and releases them all and takes it offline at close', function () {
    $bridge = new TestImageBridge(test()->app);
    test()->app->registerInstance('image-bridge:test', $bridge);
    test()->app['config']['images.default'] = 'test';

    expect(Images::open())->toBeTrue()
        ->and($bridge->online())->toBeTrue();

    $image = Images::image(ImageFixtures::path('opaque.png'));

    expect($image->status())->toBe(ImageStatus::LOADED)
        ->and(Images::image(ImageFixtures::path('opaque.png')))->toBe($image)
        ->and(Images::image(ImageFixtures::path('alpha.png')))->not->toBe($image);

    Images::close();

    expect($image->status())->not->toBe(ImageStatus::LOADED)
        ->and($bridge->online())->toBeFalse()
        ->and(test()->app->make('log')->logged('refused'))->toBeFalse();
});

it('decodes nothing, and logs nothing, when no image library is configured', function () {
    expect(Images::open())->toBeFalse()
        ->and(Images::image(ImageFixtures::path('opaque.png')))->toBeNull()
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('logs a configured library no package registered', function () {
    test()->app['config']['images.default'] = 'missing';

    expect(Images::image(ImageFixtures::path('opaque.png')))->toBeNull()
        ->and(test()->app->make('log')->logged('image library [missing] is named in config.images.default, and no package registered it'))->toBeTrue();
});
