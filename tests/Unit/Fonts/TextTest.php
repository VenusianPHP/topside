<?php

use Surface\Fonts\Text;
use Surface\Fonts\Fonts;
use Surface\Fonts\TextSettingManager;
use Surface\Fonts\FontsServiceProvider;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Venusian\Topside\Tests\Fixtures\Fonts\TestTextSetter;
use Venusian\Topside\Tests\Fixtures\Fonts\TestParagraphSetter;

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

it('names painting.text when that is the setting no package answers', function () {
    test()->app['config']['painting.default'] = 'shaded';
    test()->app['config']['painting.text'] = 'absent';

    expect(Text::line('Hamburgefonstiv', 'body', 32.0))->toBeNull()
        ->and(Text::open())->toBe(0)
        ->and(test()->app->make('log')->logged('Text was not set: config.painting.text names [absent], but'))->toBeTrue()
        ->and(test()->app->make('log')->logged('Fonts were not opened: config.painting.text names [absent], but'))->toBeTrue();
});

it('sets a line with the library config.painting.text names when the painting library added no driver', function () {
    test()->app['config']['painting.default'] = 'shaded';
    test()->app['config']['painting.text'] = 'test';

    $line = Text::line('Hamburgefonstiv', 'body', 16.0);

    expect($line)->not->toBeNull()
        ->and($line->library())->toBe('test')
        ->and(test()->app->make(TextSettingManager::class)->getDefaultDriver())->toBe('test');

    // A painting library that sets its own text never reads painting.text.
    test()->app['config']['painting.default'] = 'test';
    test()->app['config']['painting.text'] = 'absent';

    expect(test()->app->make(TextSettingManager::class)->getDefaultDriver())->toBe('test');
});

it('sets a paragraph to a width in a font config lists, with the driver of the painting library config names', function () {
    $setter = new TestParagraphSetter();
    test()->app['config']['painting.default'] = 'wraps';
    test()->app->make(TextSettingManager::class)->extend('wraps', fn() => $setter);

    $paragraph = Text::paragraph('Hamburgefonstiv', 'body', 32.0, 6.0, TextAlign::CENTER);
    $left = Text::paragraph('Hamburgefonstiv', 'body', 32.0, 6.0);

    expect($paragraph)->not->toBeNull()
        ->and($paragraph->text())->toBe('Hamburgefonstiv')
        ->and($paragraph->font()->file)->toBe(test()->file)
        ->and($paragraph->width())->toBe(6.0)
        ->and($paragraph->align())->toBe(TextAlign::CENTER)
        ->and($paragraph->lines())->toBe(3)
        ->and($paragraph->height())->toBe(96.0)
        ->and($paragraph->ascent())->toBe(24.0)
        ->and($left->align())->toBe(TextAlign::LEFT)
        ->and($setter->calls)->toHaveCount(2)
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('sets no paragraph with a library that sets lines only, in a font config does not list, or to no width, and says why', function () {
    $log = test()->app->make('log');

    expect(Text::paragraph('Hamburgefonstiv', 'body', 32.0, 6.0))->toBeNull()
        ->and($log->logged('Text was not set in a paragraph: [test] sets lines only, it has no call that wraps text.'))->toBeTrue()
        ->and(Text::paragraph('Hamburgefonstiv', 'heading', 32.0, 6.0))->toBeNull()
        ->and($log->logged('Font [heading] is not loaded'))->toBeTrue()
        ->and(Text::paragraph('Hamburgefonstiv', 'body', 32.0, 0.0))->toBeNull()
        ->and($log->logged('Text was not set in a paragraph: its width [0] is not over 0.'))->toBeTrue()
        ->and(test()->setter->calls)->toBe([]);
});
