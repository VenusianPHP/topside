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
    'catalogs' => ['typography.catalogs', FontCatalogLibraryManager::class, 'catalog', 'typography.catalog', ['c', 'php']],
    'shapers' => ['typography.shapers', FontShaperLibraryManager::class, 'shaper', 'typography.shaper', ['c', 'php']],
    'faces' => ['typography.faces', FontFaceLibraryManager::class, 'face', 'typography.face', ['c', 'php']],
    'breakers' => ['typography.breakers', LineBreakerLibraryManager::class, 'line breaker', 'typography.breaker', []],
    'orderers' => ['typography.orderers', TextOrdererLibraryManager::class, 'text orderer', 'typography.orderer', []],
    'typesetters' => ['typography.typesetters', TypesetterManager::class, 'typesetter', 'typography.typesetter', ['c', 'php', 'auto']],
    'rasterizers' => ['typography.rasterizers', RasterizerManager::class, 'rasterizer', 'typography.rasterizer', ['c', 'php', 'auto']],
]);

/* The managers that make no driver themselves, whose configured name is a library package's. */
dataset('library managers', [
    'breakers' => [LineBreakerLibraryManager::class, 'line breaker', 'typography.breaker'],
    'orderers' => [TextOrdererLibraryManager::class, 'text orderer', 'typography.orderer'],
]);

it('is registered once, under its name and its class', function (string $name, string $class): void {
    expect(app($name))->toBeInstanceOf($class)
        ->and(app($class))->toBe(app($name));
})->with('typography managers');

it('gives what config/typography.php names', function (): void {
    expect(config('typography.catalog'))->toBe('c')
        ->and(config('typography.shaper'))->toBe('c')
        ->and(config('typography.face'))->toBe('c')
        ->and(config('typography.breaker'))->toBe('c')
        ->and(config('typography.orderer'))->toBe('c')
        ->and(config('typography.typesetter'))->toBe('auto')
        ->and(config('typography.rasterizer'))->toBe('auto')
        ->and(config('typography.kept'))->toBe(512)
        ->and(config('typography.masks'))->toBe(8 * 1024 * 1024);
});

it('refuses a name no package registered, and lists the registered ones', function (string $name, string $class, string $role, string $key, array $own): void {
    $manager = new $class(app());
    $manager->extend('first', fn () => new FakeCatalogDriver());
    $manager->extend('second', fn () => new FakeCatalogDriver());

    expect(fn () => $manager->driver('third'))
        ->toThrow(TypographyException::class, "No {$role} driver is registered as 'third'. Registered: ".implode(', ', ['first', 'second', ...$own]).'.');
})->with('typography managers');

it('refuses the name its config gives when no package registered it', function (string $class, string $role, string $key): void {
    expect(fn () => (new $class(app()))->driver())
        ->toThrow(TypographyException::class, "No {$role} driver is registered as '".config($key)."'. Registered: none.");
})->with('library managers');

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
        ->and($driver->catalog()->match(new FontRequest(['Serif', 'Han']))->key())->toBe('/fonts/han.otf#0');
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

    expect($catalog->match($request)->key())->toBe('/fonts/sans.otf#0')
        ->and($catalog->covering($request, ord('A'))->key())->toBe('/fonts/sans.otf#0')
        ->and($catalog->covering($request, 0x6F22)->key())->toBe('/fonts/han.otf#0')
        ->and($catalog->covering($request, 0x1F600))->toBeNull()
        ->and($catalog->covering($request, ord('A'), 1))->toBeNull()
        ->and(fn () => $catalog->match(new FontRequest(['Serif'])))
        ->toThrow(TypographyException::class, 'The fake catalog has none of Serif. It has Sans, Han.');
});
