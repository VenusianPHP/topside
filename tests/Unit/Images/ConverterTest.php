<?php

declare(strict_types=1);

use Surface\Contracts\Images\ImageException;
use Surface\Contracts\Images\PixelConverter;
use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Engines\PixelMemory;
use Surface\Images\Converters\CPixelConverter;
use Surface\Images\Converters\PHPPixelConverter;
use Surface\Images\Converters\PixelConverterManager;
use Surface\Images\Images;
use Surface\NutsAndBolts\FormatSpec;
use Venusian\Topside\Tests\Fakes\HeldMemory;
use Venusian\Topside\Tests\Fakes\Images\FakeConverter;

/*
| The two converters, their manager, and images over memory that is really there. Pixels are written as hex, two
| digits a byte in memory order.
*/

dataset('converters', ['c', 'php']);

/** The driver, or the test skipped when its extension is not loaded. */
function converter(string $driver): PixelConverter
{
    $extension = $driver === 'c' ? 'drawlist' : 'ffi';
    if (! extension_loaded($extension)) {
        test()->markTestSkipped("The {$extension} extension is not loaded.");
    }

    return app('images.converters')->driver($driver);
}

/** Pixels that hold these bytes. */
function pixelsOf(string $hex, int $width, int $height, FormatSpec $format, ?int $stride = null): PixelMemory
{
    $memory = new HeldMemory(hex2bin(str_replace(' ', '', $hex)));

    return new PixelMemory($memory->address, $width, $height, $stride ?? $width * 4, $format, $memory);
}

/** The bytes of pixels whose rows are packed, a space between two pixels. */
function hexOf(PixelMemory $pixels): string
{
    return implode(' ', str_split(bin2hex(HeldMemory::read($pixels->address, $pixels->stride * $pixels->height)), 8));
}

/*
| One pixel: red 200, green 100, blue 50, alpha 128, straight. Premultiplied, (c * 128 + 127) / 255: 100, 50, 25. Those
| read back straight, (c * 255 + 64) / 128: 199, 100, 50. A second is clear, and a third opaque.
*/
dataset('pairs', [
    'rgba straight to bgra straight' => ['rgba-straight', 'bgra-straight', 'c8643280 c8643200 c86432ff', '3264c880 3264c800 3264c8ff'],
    'rgba straight to rgba premultiplied' => ['rgba-straight', 'rgba-premultiplied', 'c8643280 c8643200 c86432ff', '64321980 00000000 c86432ff'],
    'rgba straight to bgra premultiplied' => ['rgba-straight', 'bgra-premultiplied', 'c8643280 c8643200 c86432ff', '19326480 00000000 3264c8ff'],
    'bgra straight to rgba straight' => ['bgra-straight', 'rgba-straight', '3264c880 3264c800 3264c8ff', 'c8643280 c8643200 c86432ff'],
    'bgra straight to rgba premultiplied' => ['bgra-straight', 'rgba-premultiplied', '3264c880 3264c800 3264c8ff', '64321980 00000000 c86432ff'],
    'bgra straight to bgra premultiplied' => ['bgra-straight', 'bgra-premultiplied', '3264c880 3264c800 3264c8ff', '19326480 00000000 3264c8ff'],
    'rgba premultiplied to bgra premultiplied' => ['rgba-premultiplied', 'bgra-premultiplied', '64321980 00000000 c86432ff', '19326480 00000000 3264c8ff'],
    'rgba premultiplied to rgba straight' => ['rgba-premultiplied', 'rgba-straight', '64321980 00000000 c86432ff', 'c7643280 00000000 c86432ff'],
    'rgba premultiplied to bgra straight' => ['rgba-premultiplied', 'bgra-straight', '64321980 00000000 c86432ff', '3264c780 00000000 3264c8ff'],
    'bgra premultiplied to rgba premultiplied' => ['bgra-premultiplied', 'rgba-premultiplied', '19326480 00000000 3264c8ff', '64321980 00000000 c86432ff'],
    'bgra premultiplied to rgba straight' => ['bgra-premultiplied', 'rgba-straight', '19326480 00000000 3264c8ff', 'c7643280 00000000 c86432ff'],
    'bgra premultiplied to bgra straight' => ['bgra-premultiplied', 'bgra-straight', '19326480 00000000 3264c8ff', '3264c780 00000000 3264c8ff'],
]);

it('converts each pair by the c driver', function (string $from, string $to, string $given, string $expected): void {
    $source = pixelsOf($given, 3, 1, FormatSpec::named($from));
    $made = converter('c')->convert($source, FormatSpec::named($to), 0, 0, 3, 1);

    expect(hexOf($made))->toBe($expected)
        ->and($made->format->equals(FormatSpec::named($to)))->toBeTrue()
        ->and([$made->width, $made->height, $made->stride])->toBe([3, 1, 12])
        ->and(hexOf($source))->toBe($given);
})->with('pairs');

it('converts no pair by the php driver', function (string $from, string $to, string $given): void {
    $converter = converter('php');

    expect($converter->converts(FormatSpec::named($from), FormatSpec::named($to)))->toBeFalse()
        ->and(fn () => $converter->convert(pixelsOf($given, 3, 1, FormatSpec::named($from)), FormatSpec::named($to), 0, 0, 3, 1))
        ->toThrow(ImageException::class, 'This converter does not convert from');
})->with('pairs');

it('copies each format as it is', function (string $driver, string $format): void {
    $source = pixelsOf('c8643280 c8643200 01020304 c86432ff', 2, 2, FormatSpec::named($format));
    $made = converter($driver)->convert($source, FormatSpec::named($format), 0, 0, 2, 2);

    expect(converter($driver)->converts($source->format, FormatSpec::named($format)))->toBeTrue()
        ->and(hexOf($made))->toBe('c8643280 c8643200 01020304 c86432ff')
        ->and($made->address)->not->toBe($source->address);
})->with('converters')->with(['rgba-straight', 'bgra-straight', 'rgba-premultiplied', 'bgra-premultiplied']);

it('cuts a part out of padded rows into packed ones', function (string $driver): void {
    // Three pixels a row and one of padding.
    $source = pixelsOf('00000001 00000002 00000003 eeeeeeee 00000004 00000005 00000006 eeeeeeee 00000007 00000008 00000009 eeeeeeee', 3, 3, FormatSpec::rgba8Straight(), 16);
    $part = converter($driver)->convert($source, FormatSpec::rgba8Straight(), 1, 1, 2, 2);
    $whole = converter($driver)->convert($source, FormatSpec::rgba8Straight(), 0, 0, 3, 3);

    expect(hexOf($part))->toBe('00000005 00000006 00000008 00000009')
        ->and([$part->width, $part->height, $part->stride])->toBe([2, 2, 8])
        ->and(hexOf($whole))->toBe('00000001 00000002 00000003 00000004 00000005 00000006 00000007 00000008 00000009');
})->with('converters');

it('cuts rows out of packed ones', function (string $driver): void {
    $source = pixelsOf('00000001 00000002 00000003 00000004 00000005 00000006', 2, 3, FormatSpec::rgba8Straight());

    expect(hexOf(converter($driver)->convert($source, FormatSpec::rgba8Straight(), 0, 1, 2, 2)))->toBe('00000003 00000004 00000005 00000006')
        ->and(hexOf(converter($driver)->convert($source, FormatSpec::rgba8Straight(), 1, 0, 1, 3)))->toBe('00000002 00000004 00000006');
})->with('converters');

it('cuts a part in another format at once', function (): void {
    $source = pixelsOf('00000001 00000002 01020304 05060708', 2, 2, FormatSpec::rgba8Straight());

    expect(hexOf(converter('c')->convert($source, FormatSpec::bgra8Straight(), 1, 0, 1, 2)))->toBe('00000002 07060508');
});

it('refuses a rect that is empty or not inside', function (string $driver, array $rect): void {
    $source = pixelsOf(str_repeat('00', 24), 3, 2, FormatSpec::rgba8Straight());

    expect(fn () => converter($driver)->convert($source, FormatSpec::rgba8Straight(), ...$rect))
        ->toThrow(ImageException::class, 'The part ['.implode(', ', $rect).'] is empty or lies outside the image of 3 by 2 pixels.');
})->with('converters')->with([[[0, 0, 0, 1]], [[0, 0, 1, 0]], [[-1, 0, 1, 1]], [[0, -1, 1, 1]], [[2, 0, 2, 1]], [[0, 1, 1, 2]], [[PHP_INT_MAX, 0, 1, 1]]]);

it('refuses a format that is not one of the four', function (string $driver): void {
    $other = new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B24);
    $converter = converter($driver);

    expect($converter->converts($other, $other))->toBeFalse()
        ->and($converter->converts(FormatSpec::rgba8Straight(), $other))->toBeFalse()
        ->and($converter->converts($other, FormatSpec::rgba8Straight()))->toBeFalse();
})->with('converters');

it('refuses memory that cannot be what it says', function (string $driver): void {
    $owner = new stdClass();
    foreach ([new PixelMemory(0, 2, 2, 8, FormatSpec::rgba8Straight(), $owner), new PixelMemory(1024, 2, 2, 7, FormatSpec::rgba8Straight(), $owner)] as $pixels) {
        expect(fn () => converter($driver)->convert($pixels, FormatSpec::rgba8Straight(), 0, 0, 2, 2))->toThrow(ImageException::class, 'An image cannot be held');
    }
})->with('converters');

it('refuses when the memory cannot be had', function (string $driver): void {
    $converter = converter($driver);
    // The memory is asked for first, so nothing at the address is read.
    $source = new PixelMemory(4096, 65535, 65535, 65535 * 4, FormatSpec::rgba8Straight(), new stdClass());
    [$soft, $hard] = array_map(static fn (int|string $limit): int => $limit === 'unlimited' ? POSIX_RLIMIT_INFINITY : $limit, posix_getrlimit(POSIX_RLIMIT_AS));
    posix_setrlimit(POSIX_RLIMIT_AS, 8 << 30, $hard);
    try {
        expect(fn () => $converter->convert($source, FormatSpec::rgba8Straight(), 0, 0, 65535, 65535))
            ->toThrow(ImageException::class, 'There is no memory for an image of 65535 by 65535 pixels.');
    } finally {
        posix_setrlimit(POSIX_RLIMIT_AS, $soft, $hard);
    }
})->with('converters')->skip(PHP_OS_FAMILY !== 'Linux' || ! function_exists('posix_setrlimit'), 'only Linux holds a process to an address space limit');

it('lets its memory go with the object answered', function (string $driver): void {
    $converter = converter($driver);
    $source = pixelsOf('01020304', 1, 1, FormatSpec::rgba8Straight());
    $made = $converter->convert($source, FormatSpec::rgba8Straight(), 0, 0, 1, 1);
    $owner = WeakReference::create($made->owner);

    expect($owner->get())->not->toBeNull();
    unset($made);
    expect($owner->get())->toBeNull();
})->with('converters');

it('is registered once, under its name and its class', function (): void {
    expect(app('images.converters'))->toBeInstanceOf(PixelConverterManager::class)
        ->and(app(PixelConverterManager::class))->toBe(app('images.converters'))
        ->and(config('images.converter'))->toBe('auto');
});

it('gives the driver its config names', function (string $driver, string $class): void {
    converter($driver);
    topside(['images' => ['converter' => $driver]]);

    expect(app('images.converters')->driver())->toBeInstanceOf($class);
})->with([['c', CPixelConverter::class], ['php', PHPPixelConverter::class]]);

it('gives c by auto where the drawlist extension is loaded, else php', function (): void {
    expect(app('images.converters')->driver())->toBeInstanceOf(extension_loaded('drawlist') ? CPixelConverter::class : PHPPixelConverter::class);
});

it('gives a driver a package registered', function (): void {
    app('images.converters')->extend('fake', fn () => new FakeConverter());

    expect(app('images.converters')->driver('fake'))->toBeInstanceOf(FakeConverter::class);
});

it('refuses a name not registered, and no name, and lists those that are', function (): void {
    app('images.converters')->extend('first', fn () => new FakeConverter());
    expect(fn () => app('images.converters')->driver('other'))
        ->toThrow(ImageException::class, "No pixel converter driver is registered as 'other'. Registered: first, c, php, auto.");

    topside(['images' => ['converter' => null]]);
    expect(fn () => app('images.converters')->driver())
        ->toThrow(ImageException::class, 'No pixel converter driver is named in images.converter. Registered: c, php, auto.');
});

it('makes an image over pixels where they lie, and one over a copy', function (string $driver): void {
    converter($driver);
    topside(['images' => ['converter' => $driver]]);
    $pixels = pixelsOf('01020304 05060708', 2, 1, FormatSpec::rgba8Straight());
    $over = Images::of($pixels);
    $copy = Images::copy($pixels);
    HeldMemory::write($pixels->address, hex2bin('ffffffff'));

    expect($over->pixels(FormatSpec::rgba8Straight()))->toBe($pixels)
        ->and(hexOf($copy->pixels(FormatSpec::rgba8Straight())))->toBe('01020304 05060708')
        ->and(hexOf($copy->part(1, 0, 1, 1, FormatSpec::rgba8Straight())))->toBe('05060708');
})->with('converters');

it('gives an image in another format by the c driver, the same memory each time, and not by the php driver', function (): void {
    converter('c');
    converter('php');
    $pixels = pixelsOf('c8643280', 1, 1, FormatSpec::rgba8Straight());
    topside(['images' => ['converter' => 'c']]);
    $image = Images::of($pixels);
    $memory = $image->pixels(FormatSpec::bgra8Premultiplied());

    expect(hexOf($memory))->toBe('19326480')
        ->and($image->pixels(FormatSpec::bgra8Premultiplied()))->toBe($memory);

    topside(['images' => ['converter' => 'php']]);
    expect(Images::of($pixels)->pixels(FormatSpec::bgra8Premultiplied()))->toBeNull();
});

it('refuses pixels it cannot hold, copied or not', function (): void {
    $pixels = pixelsOf('010203', 1, 1, new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B24), 3);

    expect(fn () => Images::of($pixels))->toThrow(ImageException::class, 'An image does not hold')
        ->and(fn () => Images::copy($pixels))->toThrow(ImageException::class, 'An image does not hold');
});
