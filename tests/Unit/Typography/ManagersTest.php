<?php

declare(strict_types=1);

use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\Typography\Breakers\LineBreakerLibraryManager;
use Surface\Typography\Catalogs\FontCatalogLibraryManager;
use Surface\Typography\Faces\FontFaceLibraryManager;
use Surface\Typography\Orderers\TextOrdererLibraryManager;
use Surface\Typography\Rasterizers\RasterizerManager;
use Surface\Typography\Shapers\FontShaperLibraryManager;
use Surface\Typography\Typesetters\TypesetterManager;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalog;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalogDriver;
use Venusian\Topside\Tests\Fakes\Typography\SpaceLineBreakerDriver;

/*
| The seven managers: each registered once, each naming its driver from config/typography.php, each refusing a name
| no package registered and listing those that are, after them the names it makes itself.
*/

dataset('typography managers', [
    'catalogs' => ['typography.catalogs', FontCatalogLibraryManager::class, 'catalog', 'typography.catalog', ['c', 'php', 'auto']],
    'shapers' => ['typography.shapers', FontShaperLibraryManager::class, 'shaper', 'typography.shaper', ['c', 'php', 'auto']],
    'faces' => ['typography.faces', FontFaceLibraryManager::class, 'face', 'typography.face', ['c', 'php', 'auto']],
    'breakers' => ['typography.breakers', LineBreakerLibraryManager::class, 'line breaker', 'typography.breaker', ['c', 'php', 'auto']],
    'orderers' => ['typography.orderers', TextOrdererLibraryManager::class, 'text orderer', 'typography.orderer', ['c', 'php', 'auto']],
    'typesetters' => ['typography.typesetters', TypesetterManager::class, 'typesetter', 'typography.typesetter', ['c', 'php', 'auto']],
    'rasterizers' => ['typography.rasterizers', RasterizerManager::class, 'rasterizer', 'typography.rasterizer', ['c', 'php', 'auto']],
]);

it('is registered once, under its name and its class', function (string $name, string $class): void {
    expect(app($name))->toBeInstanceOf($class)
        ->and(app($class))->toBe(app($name));
})->with('typography managers');

it('gives what config/typography.php names', function (): void {
    expect(config('typography.catalog'))->toBe('auto')
        ->and(config('typography.shaper'))->toBe('auto')
        ->and(config('typography.face'))->toBe('auto')
        ->and(config('typography.breaker'))->toBe('auto')
        ->and(config('typography.orderer'))->toBe('auto')
        ->and(config('typography.typesetter'))->toBe('auto')
        ->and(config('typography.rasterizer'))->toBe('auto')
        ->and(config('typography.kept'))->toBe(512)
        ->and(config('typography.masks'))->toBe(8 * 1024 * 1024);
});

dataset('typography library managers', [
    'catalogs' => [FontCatalogLibraryManager::class],
    'shapers' => [FontShaperLibraryManager::class],
    'faces' => [FontFaceLibraryManager::class],
    'breakers' => [LineBreakerLibraryManager::class],
    'orderers' => [TextOrdererLibraryManager::class],
]);

it('gives the c driver by auto where the letters extension is loaded', function (string $class): void {
    if (! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }

    expect((new $class(app()))->driver('auto')->driver())->toBe('c');
})->with('typography library managers');

it('gives the php driver by auto where the letters extension is not loaded', function (string $class): void {
    if (extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is loaded.');
    }

    expect((new $class(app()))->driver('auto')->driver())->toBe('php');
})->with('typography library managers');

it('refuses a name no package registered, and lists the registered ones', function (string $name, string $class, string $role, string $key, array $own): void {
    $manager = new $class(app());
    $manager->extend('first', fn () => new FakeCatalogDriver());
    $manager->extend('second', fn () => new FakeCatalogDriver());

    expect(fn () => $manager->driver('third'))
        ->toThrow(TypographyException::class, "No {$role} driver is registered as 'third'. Registered: ".implode(', ', ['first', 'second', ...$own]).'.');
})->with('typography managers');

it('refuses the name its config gives when no package registered it, and lists its own', function (string $name, string $class, string $role, string $key, array $own): void {
    $app = topside(['typography' => [explode('.', $key)[1] => 'library']]);

    expect(fn () => (new $class($app))->driver())
        ->toThrow(TypographyException::class, "No {$role} driver is registered as 'library'. Registered: ".implode(', ', $own).'.');
})->with('typography managers');

it('refuses with no driver named, and lists the registered ones', function (string $name, string $class, string $role, string $key, array $own): void {
    $app = topside(['typography' => [explode('.', $key)[1] => null]]);
    $manager = new $class($app);
    $manager->extend('first', fn () => new FakeCatalogDriver());

    expect(fn () => $manager->driver())
        ->toThrow(TypographyException::class, "No {$role} driver is named in {$key}. Registered: ".implode(', ', ['first', ...$own]).'.');
})->with('typography managers');

it('gives the driver a package registered, made once', function (): void {
    app('typography.catalogs')->extend('fake', fn () => new FakeCatalogDriver());

    $driver = app('typography.catalogs')->driver('fake');

    expect($driver)->toBeInstanceOf(FakeCatalogDriver::class)
        ->and(app('typography.catalogs')->driver('fake'))->toBe($driver)
        ->and($driver->catalog()->match(new FontRequest(['Serif', 'Han']), 16.0)->key())->toBe('/fonts/han.otf#0');
});

it('gives a registered line breaker driver, made once', function (): void {
    app('typography.breakers')->extend('space', fn () => new SpaceLineBreakerDriver());

    $driver = app('typography.breakers')->driver('space');

    expect($driver)->toBeInstanceOf(SpaceLineBreakerDriver::class)
        ->and(app('typography.breakers')->driver('space'))->toBe($driver);
});

it('finds the fake catalog\'s faces by family and by character', function (): void {
    $catalog = new FakeCatalog();
    $request = new FontRequest(['Sans']);

    expect($catalog->match($request, 16.0)->key())->toBe('/fonts/sans.otf#0')
        ->and($catalog->covering($request, 16.0, ord('A'))->key())->toBe('/fonts/sans.otf#0')
        ->and($catalog->covering($request, 16.0, 0x6F22)->key())->toBe('/fonts/han.otf#0')
        ->and($catalog->covering($request, 16.0, 0x1F600))->toBeNull()
        ->and($catalog->covering($request, 16.0, ord('A'), 1))->toBeNull()
        ->and(fn () => $catalog->match(new FontRequest(['Serif']), 16.0))
        ->toThrow(TypographyException::class, 'The fake catalog has none of Serif. It has Sans, Han.');
});
