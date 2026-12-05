<?php

declare(strict_types=1);

use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\FontRegistry;
use Surface\Typography\Typography;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalog;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalogDriver;

/*
| Typography::font() makes the fonts typography.fonts names, through the catalog the catalogs manager gives, and
| refuses what the design says it refuses. The catalog is the fake one, with 'Sans' and 'Han'.
*/

/** A core whose typography config is $typography over the package's, with the fake catalog registered and named. */
function fontsApp(array $typography): void
{
    topside(['typography' => ['catalog' => 'fake', ...$typography]]);
    app('typography.catalogs')->extend('fake', fn () => new FakeCatalogDriver());
}

it('makes a font that asks by families, matched by the catalog, with no source', function (): void {
    fontsApp(['fonts' => ['body' => ['families' => ['Serif', 'Han'], 'weight' => 700, 'slant' => 'italic', 'size' => 14]]]);

    $font = Typography::font('body');

    expect($font->request->families)->toBe(['Serif', 'Han'])
        ->and($font->request->weight)->toBe(700)
        ->and($font->request->slant)->toBe(FontSlant::ITALIC)
        ->and($font->size)->toBe(14.0)
        ->and($font->source)->toBeNull();
});

it('gives the default font with no name, and the same font each time', function (): void {
    fontsApp(['fonts' => ['body' => ['families' => ['Sans'], 'size' => 12.5]], 'default' => 'body']);

    expect(Typography::font()->size)->toBe(12.5)
        ->and(Typography::font())->toBe(Typography::font('body'))
        ->and(app('typography'))->toBe(app(FontRegistry::class));
});

/**
 * Runs $test with the fake catalog's two faces written as empty files in a directory of their own, under the base
 * path, and removes them after. $test is given the directory's name.
 */
function withFontFiles(Closure $test): void
{
    $name = 'topside-fonts-'.getmypid();
    $directory = app()->basePath($name);
    @mkdir($directory);
    touch("{$directory}/sans.otf");
    touch("{$directory}/han.otf");
    try {
        app('typography.catalogs')->extend('fake', fn () => new FakeCatalogDriver(new FakeCatalog("{$directory}/sans.otf", "{$directory}/han.otf")));
        $test($name);
    } finally {
        unlink("{$directory}/sans.otf");
        unlink("{$directory}/han.otf");
        rmdir($directory);
    }
}

it('makes a font that names a file, absolute or under the base path, asking for what its face declares', function (): void {
    $name = 'topside-fonts-'.getmypid();
    fontsApp(['fonts' => [
        'absolute' => ['file' => app()->basePath("{$name}/han.otf"), 'index' => 0, 'size' => 28],
        'relative' => ['file' => "{$name}/sans.otf", 'size' => 9],
    ]]);

    withFontFiles(function (string $name): void {
        $absolute = Typography::font('absolute');
        $relative = Typography::font('relative');

        expect($absolute->source->key())->toBe(app()->basePath("{$name}/han.otf").'#0')
            ->and($absolute->request->key())->toBe('han|700|italic')
            ->and($absolute->size)->toBe(28.0)
            ->and($relative->source->key())->toBe(app()->basePath("{$name}/sans.otf").'#0')
            ->and($relative->request->key())->toBe('sans|400|upright');
    });
});

it('puts the families, weight and slant a file entry gives in place of what its face declares', function (): void {
    $name = 'topside-fonts-'.getmypid();
    fontsApp(['fonts' => [
        'families' => ['file' => "{$name}/han.otf", 'size' => 12, 'families' => ['Brush', 'Sans']],
        'weight' => ['file' => "{$name}/han.otf", 'size' => 12, 'weight' => 300],
        'slant' => ['file' => "{$name}/han.otf", 'size' => 12, 'slant' => 'oblique'],
    ]]);

    withFontFiles(function (): void {
        expect(Typography::font('families')->request->key())->toBe('brush,sans|700|italic')
            ->and(Typography::font('weight')->request->key())->toBe('han|300|italic')
            ->and(Typography::font('slant')->request->key())->toBe('han|700|oblique');
    });
});

it('refuses a file the catalog cannot read, with its key', function (): void {
    $name = 'topside-fonts-'.getmypid();
    fontsApp(['fonts' => ['other' => ['file' => "{$name}/sans.otf", 'index' => 1, 'size' => 12]]]);

    withFontFiles(function (string $name): void {
        expect(fn () => Typography::font('other'))
            ->toThrow(TypographyException::class, 'The fake catalog cannot read '.app()->basePath("{$name}/sans.otf").'#1.');
    });
});

it('refuses with no name and no default', function (): void {
    fontsApp([]);

    expect(fn () => Typography::font())->toThrow(TypographyException::class, 'No font was named, and typography.default names none.');
});

it('refuses a name typography.fonts lacks, naming those it has', function (): void {
    fontsApp(['fonts' => ['body' => ['families' => ['Sans'], 'size' => 12]]]);

    expect(fn () => Typography::font('title'))->toThrow(TypographyException::class, "There is no font named 'title' in typography.fonts. It has: body.");
});

it('refuses an entry with neither families nor a file, with no numeric size, or with another slant', function (): void {
    fontsApp(['fonts' => [
        'neither' => ['size' => 12],
        'unsized' => ['families' => ['Sans'], 'size' => '12'],
        'leaning' => ['families' => ['Sans'], 'size' => 12, 'slant' => 'leaning'],
    ]]);

    expect(fn () => Typography::font('neither'))->toThrow(TypographyException::class, "The font 'neither' names neither families nor a file.")
        ->and(fn () => Typography::font('unsized'))->toThrow(TypographyException::class, "The font 'unsized' has no numeric size.")
        ->and(fn () => Typography::font('leaning'))->toThrow(TypographyException::class, "The font 'leaning' has the slant 'leaning': it is upright, italic or oblique.");
});

it('refuses a file that does not exist, naming it', function (): void {
    fontsApp(['fonts' => ['gone' => ['file' => '/fonts/gone.otf', 'size' => 12]]]);

    expect(fn () => Typography::font('gone'))->toThrow(TypographyException::class, "The font 'gone' names the file /fonts/gone.otf, which does not exist.");
});

it('refuses families the catalog has none of, naming the catalog and the families it has', function (): void {
    fontsApp(['fonts' => ['body' => ['families' => ['Serif'], 'size' => 12]]]);

    expect(fn () => Typography::font('body'))->toThrow(
        TypographyException::class,
        "The font 'body' asks for families the 'fake' catalog does not have. The fake catalog has none of Serif. It has Sans, Han.",
    );
});

it('refuses a size that is not above 0', function (): void {
    fontsApp(['fonts' => ['body' => ['families' => ['Sans'], 'size' => 0]]]);

    expect(fn () => Typography::font('body'))->toThrow(TypographyException::class, "A font's size is a finite number above 0, got 0.");
});
