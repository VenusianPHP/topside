<?php

use Surface\Fonts\Text;
use Surface\Fonts\Fonts;
use Surface\Fonts\TextSettingManager;
use Surface\Fonts\FontsServiceProvider;
use Venusian\Topside\Tests\Fixtures\Fonts\TestTextSetter;

/**
 * A font file the app ships, in a temporary folder config lists, found as the bootstrapper finds it;
 * and the Fonts provider registered with the test library's text setting driver added to the
 * manager, as a painting library's package adds its own.
 */
beforeEach(function () {
    test()->folder = sys_get_temp_dir().'/topside-text-'.getmypid();
    @mkdir(test()->folder);
    test()->file = test()->folder.'/Body.ttf';
    file_put_contents(test()->file, 'font');
    test()->file = realpath(test()->file);

    test()->app['config']['fonts.paths'] = [test()->folder];
    test()->app['config']['fonts.fonts'] = ['body' => ['file' => 'Body.ttf']];
    test()->app['config']['painting.default'] = 'test';

    (new FontsServiceProvider(test()->app))->register();
    test()->setter = new TestTextSetter();
    test()->app->make(TextSettingManager::class)->extend('test', fn() => test()->setter);
    Fonts::load();
});

afterEach(function () {
    unlink(test()->file);
    rmdir(test()->folder);
});

it('sets a line in a font config lists, with the driver of the painting library config names', function () {
    $line = Text::line('Hamburgefonstiv', 'body', 32.0);

    expect($line)->not->toBeNull()
        ->and($line->text())->toBe('Hamburgefonstiv')
        ->and($line->size())->toBe(32.0)
        ->and($line->font()->file)->toBe(test()->file)
        ->and($line->ascent())->toBe(24.0)
        ->and(test()->setter->calls)->toHaveCount(1)
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('sets no line in a font config does not list, and asks no driver', function () {
    expect(Text::line('Hamburgefonstiv', 'heading', 32.0))->toBeNull()
        ->and(test()->setter->calls)->toBe([])
        ->and(test()->app->make('log')->logged('Font [heading] is not loaded'))->toBeTrue();
});

it('sets no line when config names no painting library, and says why', function () {
    test()->app['config']['painting.default'] = null;

    expect(Text::line('Hamburgefonstiv', 'body', 32.0))->toBeNull()
        ->and(test()->app->make('log')->logged('Text was not set: config.painting.default names no painting library to set it.'))->toBeTrue();
});

it('sets no line when no package added a driver for the painting library config names, and says which', function () {
    test()->app['config']['painting.default'] = 'absent';

    expect(Text::line('Hamburgefonstiv', 'body', 32.0))->toBeNull()
        ->and(test()->app->make('log')->logged('Text was not set: config.painting.default names [absent], but no package has added a text setting driver of that name.'))->toBeTrue();
});
