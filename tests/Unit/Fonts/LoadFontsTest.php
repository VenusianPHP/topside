<?php

use Surface\Fonts\Text;
use Surface\Fonts\Fonts;
use Surface\Fonts\FontFileFinder;
use Surface\Fonts\TextSettingManager;
use Surface\Fonts\FontRepository;
use Surface\Fonts\FontFinderManager;
use Surface\Fonts\FontsServiceProvider;
use Surface\Core\Bootstrap\LoadFonts;
use Venusian\Topside\Tests\Fixtures\Fonts\TestFontFinder;
use Venusian\Topside\Tests\Fixtures\Fonts\TestTextSetter;

/**
 * The fonts an application ships, in a temporary folder, and a font finder standing in for the
 * system with two families installed.
 */
beforeEach(function () {
    $root = sys_get_temp_dir().'/topside-fonts-'.bin2hex(random_bytes(6));

    foreach (['Body.ttf', 'brand/Title.otf'] as $file) {
        @mkdir(dirname("{$root}/{$file}"), 0777, true);
        file_put_contents("{$root}/{$file}", $file);
    }

    test()->root = realpath($root);
    test()->finder = new TestFontFinder(test()->app);
    test()->finder->installed = [
        'System Sans' => ['file' => '/system/fonts/SystemSans.ttc', 'face' => 0],
        'System Sans:bold' => ['file' => '/system/fonts/SystemSans.ttc', 'face' => 1, 'instance' => 4],
    ];

});

/**
 * The application's fonts over the temporary folder, with the test finder added as the "test" driver.
 */
function fontsWithTestFinder(): FontRepository
{
    $manager = new FontFinderManager(test()->app);
    $manager->extend('test', fn() => test()->finder);
    test()->app->registerInstance(FontFinderManager::class, $manager);
    test()->app->registerInstance(FontRepository::class, new FontRepository(
        test()->app,
        new FontFileFinder([null, test()->root]),
        $manager,
    ));

    return test()->app->make(FontRepository::class);
}

afterEach(function () {
    unlink(test()->root.'/brand/Title.otf');
    unlink(test()->root.'/Body.ttf');
    rmdir(test()->root.'/brand');
    rmdir(test()->root);
});

it('loads the fonts the application ships from its own folders, and asks the system for the rest by name', function () {
    $root = test()->root;
    test()->app['config']['fonts.finders.default'] = 'test';
    test()->app['config']['fonts.fonts'] = [
        'body' => ['file' => 'Body.ttf'],
        'title' => ['file' => 'brand/Title.otf', 'face' => 2],
        'direct' => ['file' => "{$root}/brand/Title.otf"],
        'System Sans' => [],
        'strong' => ['family' => 'System Sans:bold'],
        'unshipped' => ['file' => 'Unshipped.ttf', 'family' => 'System Sans', 'face' => 3],
    ];

    $fonts = fontsWithTestFinder();

    (new LoadFonts())->bootstrap(test()->app);

    $log = test()->app->make('log');

    expect($fonts->names())->toBe(['body', 'title', 'direct', 'System Sans', 'strong', 'unshipped'])
        ->and($fonts->font('body')->file)->toBe("{$root}/Body.ttf")
        ->and($fonts->font('body')->face_index)->toBe(0)
        ->and($fonts->font('title')->file)->toBe("{$root}/brand/Title.otf")
        ->and($fonts->font('title')->face_index)->toBe(2)
        ->and($fonts->font('direct')->file)->toBe("{$root}/brand/Title.otf")
        ->and($fonts->font('System Sans')->file)->toBe('/system/fonts/SystemSans.ttc')
        ->and($fonts->font('System Sans')->face_index)->toBe(0)
        ->and($fonts->font('strong')->face_index)->toBe(1)
        ->and($fonts->font('strong')->instance)->toBe(4)
        ->and($fonts->font('System Sans')->instance)->toBe(0)
        ->and($fonts->font('unshipped')->file)->toBe('/system/fonts/SystemSans.ttc')
        ->and($fonts->font('unshipped')->face_index)->toBe(0)
        ->and($log->warnings)->toBe([])
        // The system is asked only for the fonts that are not shipped, and is let go afterwards.
        ->and(test()->finder->calls)->toBe(['bringOnline', 'find:System Sans', 'find:System Sans:bold', 'find:System Sans', 'takeOffline'])
        ->and(test()->finder->online())->toBeFalse()
        ->and($fonts->has('unlisted'))->toBeFalse()
        ->and($fonts->font('unlisted'))->toBeNull()
        ->and($log->logged('Font [unlisted] is not loaded'))->toBeTrue();
});

it('loads the nearest font the system has for a name it lacks, and logs which, or leaves the font out when the system answers none', function () {
    test()->app['config']['fonts.finders.default'] = 'test';
    test()->app['config']['fonts.fonts'] = ['ghost' => ['family' => 'Ghost Serif']];
    test()->finder->nearest = 'System Sans';

    $fonts = fontsWithTestFinder();
    $log = test()->app->make('log');

    expect($fonts->load())->toBe(1)
        ->and($fonts->font('ghost')->file)->toBe('/system/fonts/SystemSans.ttc')
        ->and($log->logged('Font [ghost]: the system has no [Ghost Serif], so its [System Sans] at [/system/fonts/SystemSans.ttc] stands in for it.'))->toBeTrue();

    test()->finder->nearest = null;

    expect($fonts->load())->toBe(0)
        ->and($fonts->has('ghost'))->toBeFalse()
        ->and($log->logged('Font [ghost] was not loaded: it names no file, and the system has no font for [Ghost Serif].'))->toBeTrue();
});

it('loads only the shipped fonts when no finder is named, none of that name was added, or it cannot come online', function () {
    test()->app['config']['fonts.fonts'] = [
        'body' => ['file' => 'Body.ttf'],
        'System Sans' => [],
    ];
    $fonts = fontsWithTestFinder();
    $log = test()->app->make('log');

    expect($fonts->load())->toBe(1)
        ->and($fonts->names())->toBe(['body'])
        ->and(test()->finder->calls)->toBe([])
        ->and($log->logged('Font [System Sans] was not loaded: it names no file, and no font finder is online to ask the system for [System Sans].'))->toBeTrue();

    test()->app['config']['fonts.finders.default'] = 'absent';

    expect($fonts->load())->toBe(1)
        ->and($log->logged('Font finder [absent] is named in config.fonts.finders.default, but no package has added a driver of that name.'))->toBeTrue();

    test()->app['config']['fonts.finders.default'] = 'test';
    test()->finder->available = false;

    expect($fonts->load())->toBe(1)
        ->and(test()->finder->calls)->toBe(['bringOnline']);
});

it('opens each font it found in the painting library\'s text setting driver, once, and lets them go on close', function () {
    $root = test()->root;
    test()->app['config']['fonts.paths'] = [$root];
    test()->app['config']['fonts.fonts'] = [
        'body' => ['file' => 'Body.ttf'],
        'title' => ['file' => 'brand/Title.otf'],
        'missing' => ['file' => 'Missing.ttf'],
    ];
    test()->app['config']['painting.default'] = 'test';
    (new FontsServiceProvider(test()->app))->register();
    $setter = new TestTextSetter();
    $setter->refused = ["{$root}/brand/Title.otf"];
    test()->app->make(TextSettingManager::class)->extend('test', fn() => $setter);
    $log = test()->app->make('log');

    (new LoadFonts())->bootstrap(test()->app);

    expect($setter->opens)->toBe(["open:{$root}/Body.ttf", "open:{$root}/brand/Title.otf"])
        ->and($log->logged("Font [{$root}/brand/Title.otf] face [0] instance [0] was not opened: [test], which sets the text, refused it."))->toBeTrue()
        // A font already open is not opened again.
        ->and(Text::open())->toBe(1)
        ->and($setter->opens)->toHaveCount(3);

    Text::close();

    expect($setter->opens)->toBe([
        "open:{$root}/Body.ttf",
        "open:{$root}/brand/Title.otf",
        "open:{$root}/brand/Title.otf",
        "close:{$root}/Body.ttf",
    ]);
});

it('opens no font and logs nothing when config names no painting library', function () {
    test()->app['config']['fonts.paths'] = [test()->root];
    test()->app['config']['fonts.fonts'] = ['body' => ['file' => 'Body.ttf']];
    test()->app['config']['painting.default'] = null;
    (new FontsServiceProvider(test()->app))->register();
    $setter = new TestTextSetter();
    test()->app->make(TextSettingManager::class)->extend('test', fn() => $setter);

    (new LoadFonts())->bootstrap(test()->app);

    expect(Fonts::names())->toBe(['body'])
        ->and($setter->opens)->toBe([])
        ->and(test()->app->make('log')->warnings)->toBe([]);
});

it('answers statically through Fonts once the provider has registered, from the storage folder when no path is listed', function () {
    // The application's storage folder holds its fonts when no path is listed.
    $storage = test()->app->storagePath('fonts');
    $made = array_values(array_filter([test()->app->storagePath(), $storage], fn(string $folder) => !is_dir($folder)));
    @mkdir($storage, 0777, true);
    copy(test()->root.'/Body.ttf', "{$storage}/StorageBody.ttf");
    test()->app['config']['fonts.paths'] = [];
    test()->app['config']['fonts.fonts'] = ['body' => ['file' => 'StorageBody.ttf']];
    (new FontsServiceProvider(test()->app))->register();

    (new LoadFonts())->bootstrap(test()->app);

    $fonts = test()->app->make(FontRepository::class);

    expect(Fonts::names())->toBe(['body'])
        ->and(Fonts::has('body'))->toBeTrue()
        ->and(Fonts::font('body'))->toBe($fonts->font('body'))
        ->and(Fonts::font('unlisted'))->toBeNull()
        ->and(Fonts::font('body')->file)->toBe(realpath("{$storage}/StorageBody.ttf"))
        ->and(Fonts::load())->toBe(1);

    unlink("{$storage}/StorageBody.ttf");

    foreach (array_reverse($made) as $folder) {
        rmdir($folder);
    }
});
