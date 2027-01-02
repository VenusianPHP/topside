<?php

use Surface\Fonts\FontLoading;
use Surface\Fonts\FontLoadingManager;
use Surface\Fonts\FontsServiceProvider;
use Surface\Contracts\Drawing\Commands\FontSource;
use Venusian\Topside\Tests\Fixtures\Fonts\TestFontLoader;

/**
 * A font file in a temporary folder, and the Fonts provider registered with the test library's
 * driver added to the manager, as a library's package adds its own.
 */
beforeEach(function () {
    test()->file = tempnam(sys_get_temp_dir(), 'topside-font-');
    file_put_contents(test()->file, 'font');
    test()->file = realpath(test()->file);

    (new FontsServiceProvider(test()->app))->register();
    test()->loader = new TestFontLoader(test()->app);
    test()->app->make(FontLoadingManager::class)->extend('test', fn() => test()->loader);
});

afterEach(function () {
    unlink(test()->file);
});

it('hands a package the driver it names, online, and nothing for a name no package added', function () {
    $log = test()->app->make('log');

    expect(FontLoading::driver('test'))->toBe(test()->loader)
        ->and(test()->loader->online())->toBeTrue()
        ->and(FontLoading::driver('test'))->toBe(test()->loader)
        ->and(test()->loader->calls)->toBe(['bringOnline'])
        ->and(FontLoading::driver('absent'))->toBeNull()
        ->and($log->logged('Font loading driver [absent] was asked for, but no package has added a driver of that name.'))->toBeTrue();

    test()->loader->reset();
    test()->loader->available = false;

    expect(FontLoading::driver('test'))->toBeNull();
});

it('opens each file, face and named instance once, opens it anew after release, and refuses a missing file, an offline library and a refused face', function () {
    $file = test()->file;
    $loader = FontLoading::driver('test');
    $log = test()->app->make('log');

    $body = $loader->load(new FontSource($file));
    $bold = $loader->load(new FontSource($file, 1));
    $instance = $loader->load(new FontSource($file, 0, [], 236));

    expect($body->loaded())->toBeTrue()
        ->and($body->native())->toBe(1)
        ->and($body->source()->file)->toBe($file)
        ->and($loader->load(new FontSource(dirname($file).'/./'.basename($file))))->toBe($body)
        ->and($bold->native())->toBe(2)
        ->and($bold->source()->face_index)->toBe(1)
        ->and($instance)->not->toBe($body)
        ->and($instance->source()->instance)->toBe(236)
        ->and($loader->load(new FontSource($file, 0, [], 236)))->toBe($instance)
        ->and($loader->takeOffline())->toBeFalse()
        ->and($log->logged('a font is still open'))->toBeTrue();

    $body->release();

    expect($body->loaded())->toBeFalse()
        ->and($body->native())->toBeNull()
        ->and($body->load())->toBeFalse()
        ->and($loader->load(new FontSource($file))->native())->toBe(4)
        ->and($loader->load(new FontSource(dirname($file).'/missing.ttf')))->toBeNull()
        ->and($log->logged('was not loaded: there is no file there.'))->toBeTrue();

    test()->loader->refused = ["{$file}#4"];

    expect($loader->load(new FontSource($file, 4)))->toBeNull()
        ->and($log->logged("Font [{$file}] face [4] instance [0] was not loaded: its library refused it."))->toBeTrue();

    $bold->release();
    $instance->release();
    $loader->load(new FontSource($file))->release();

    expect($loader->takeOffline())->toBeTrue()
        ->and($loader->load(new FontSource($file)))->toBeNull()
        ->and($log->logged('was not loaded: its library is offline.'))->toBeTrue()
        ->and(test()->loader->calls)->toBe(['bringOnline', "open:{$file}#0", "open:{$file}#1", "open:{$file}#0", 'close:1', "open:{$file}#0", 'close:2', 'close:3', 'close:4']);
});

it('opens a variable font once for each set of axis values, in whatever order they are given', function () {
    $loader = FontLoading::driver('test');
    $font = fn (array $axes) => $loader->load(new FontSource(test()->file, 0, $axes));
    $heavy = $font(['wght' => 700.0, 'wdth' => 90.0]);

    expect($font(['wdth' => 90.0, 'wght' => 700.0]))->toBe($heavy)
        ->and($font(['wght' => 400.0, 'wdth' => 90.0]))->not->toBe($heavy)
        ->and($font([]))->not->toBe($heavy);
});
