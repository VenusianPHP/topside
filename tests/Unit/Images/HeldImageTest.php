<?php

declare(strict_types=1);

use Surface\Contracts\Images\ImageException;
use Surface\Contracts\NutsAndBolts\AlphaKind;
use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\ChannelOrder;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Contracts\NutsAndBolts\ScanDirection;
use Surface\Engines\PixelMemory;
use Surface\Images\HeldImage;
use Surface\NutsAndBolts\FormatSpec;
use Venusian\Topside\Tests\Fakes\Images\FakeConverter;

/*
| What a held image answers and what it refuses, over a converter that writes nothing: what it was asked to convert,
| and how often.
*/

function heldPixels(int $width = 30, int $height = 20, ?int $stride = null, ?FormatSpec $format = null, int $address = 1024): PixelMemory
{
    return new PixelMemory($address, $width, $height, $stride ?? $width * 4, $format ?? FormatSpec::rgba8Straight(), new stdClass());
}

function heldImage(PixelMemory $pixels, ?FakeConverter $converter = null): HeldImage
{
    return new HeldImage($pixels, static fn (): FakeConverter => $converter ?? throw new LogicException('The converter was asked for.'));
}

it('answers its own memory in its own format, and asks for no converter', function (): void {
    $pixels = heldPixels();
    $image = heldImage($pixels);

    expect($image->size())->toBe([30, 20])
        ->and($image->pixels(FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Straight()))->toBe($pixels)
        ->and($image->part(0, 0, 30, 20, FormatSpec::rgba8Straight()))->toBe($pixels);
});

it('converts its own format when its rows are not packed', function (): void {
    $pixels = heldPixels(stride: 128);
    $converter = new FakeConverter(FormatSpec::rgba8Straight());
    $memory = heldImage($pixels, $converter)->pixels(FormatSpec::rgba8Straight());

    expect($memory->stride)->toBe(120)
        ->and($converter->converted)->toEqual([[$pixels, FormatSpec::rgba8Straight(), 0, 0, 30, 20]]);
});

it('converts to the first format asked that the converter writes, once', function (): void {
    $pixels = heldPixels();
    $converter = new FakeConverter(FormatSpec::rgba8Premultiplied(), FormatSpec::bgra8Premultiplied());
    $image = heldImage($pixels, $converter);
    $asked = [FormatSpec::bgra8Straight(), FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Premultiplied()];
    $memory = $image->pixels(...$asked);

    expect($image->pixels(...$asked))->toBe($memory)
        ->and($image->pixels(FormatSpec::bgra8Premultiplied()))->toBe($memory)
        ->and($image->pixels(FormatSpec::rgba8Premultiplied()))->not->toBe($memory)
        ->and($converter->converted)->toEqual([
            [$pixels, FormatSpec::bgra8Premultiplied(), 0, 0, 30, 20],
            [$pixels, FormatSpec::rgba8Premultiplied(), 0, 0, 30, 20],
        ]);
});

it('converts each part and format once, its own format too', function (): void {
    $pixels = heldPixels();
    $converter = new FakeConverter(FormatSpec::rgba8Straight(), FormatSpec::bgra8Premultiplied());
    $image = heldImage($pixels, $converter);
    $part = $image->part(3, 4, 5, 6, FormatSpec::rgba8Straight());

    expect($image->part(3, 4, 5, 6, FormatSpec::rgba8Straight()))->toBe($part)
        ->and($image->part(3, 4, 5, 6, FormatSpec::bgra8Premultiplied()))->not->toBe($part)
        ->and($image->part(4, 3, 5, 6, FormatSpec::rgba8Straight()))->not->toBe($part)
        ->and($converter->converted)->toEqual([
            [$pixels, FormatSpec::rgba8Straight(), 3, 4, 5, 6],
            [$pixels, FormatSpec::bgra8Premultiplied(), 3, 4, 5, 6],
            [$pixels, FormatSpec::rgba8Straight(), 4, 3, 5, 6],
        ]);
});

it('answers null when it gives none of the formats', function (): void {
    $image = heldImage(heldPixels(), new FakeConverter());

    expect($image->pixels(FormatSpec::bgra8Straight()))->toBeNull()
        ->and($image->pixels())->toBeNull()
        ->and($image->part(0, 0, 1, 1, FormatSpec::bgra8Straight()))->toBeNull();
});

it('copies its pixels in their own format', function (): void {
    $pixels = heldPixels(stride: 128);
    $converter = new FakeConverter();
    $copy = heldImage($pixels, $converter)->copy();

    expect($converter->converted)->toEqual([[$pixels, FormatSpec::rgba8Straight(), 0, 0, 30, 20]])
        ->and($copy->pixels(FormatSpec::rgba8Straight())->address)->toBe(4096);
});

it('refuses a part that is empty or not inside it', function (int $x, int $y, int $width, int $height): void {
    expect(fn () => heldImage(heldPixels())->part($x, $y, $width, $height, FormatSpec::rgba8Straight()))
        ->toThrow(ImageException::class, "The part [{$x}, {$y}, {$width}, {$height}] is empty or lies outside the image of 30 by 20 pixels.");
})->with([
    [0, 0, 0, 5], [0, 0, 5, 0], [-1, 0, 5, 5], [0, -1, 5, 5], [26, 0, 5, 5], [0, 16, 5, 5], [0, 0, 31, 20], [PHP_INT_MAX, 0, 1, 1], [0, 0, PHP_INT_MAX, 1],
]);

it('holds the four formats', function (FormatSpec $format): void {
    expect(heldImage(heldPixels(format: $format))->size())->toBe([30, 20]);
})->with([
    fn () => FormatSpec::bgra8Premultiplied(), fn () => FormatSpec::rgba8Premultiplied(), fn () => FormatSpec::bgra8Straight(), fn () => FormatSpec::rgba8Straight(),
]);

it('refuses any other format, and names it', function (FormatSpec $format): void {
    expect(fn () => heldImage(heldPixels(format: $format)))->toThrow(ImageException::class, "'{$format->describe()}'");
})->with([
    '16-bit' => fn () => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16),
    'alpha first' => fn () => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B32, channel_order: ChannelOrder::ARGB, alpha: AlphaKind::STRAIGHT),
    'bottom row first' => fn () => new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B32, ScanDirection::BOTTOM_TO_TOP),
]);

it('refuses a side that is not 1 to 65535 pixels', function (int $width, int $height): void {
    expect(fn () => heldImage(heldPixels($width, $height)))->toThrow(ImageException::class, "An image of {$width} by {$height} pixels cannot be held");
})->with([[0, 1], [1, 0], [65536, 1], [1, 65536]]);

it('holds a side of 65535 pixels', function (): void {
    expect(heldImage(heldPixels(65535, 65535))->size())->toBe([65535, 65535]);
});

it('refuses an address of 0 and rows shorter than their pixels', function (PixelMemory $pixels): void {
    expect(fn () => heldImage($pixels))->toThrow(ImageException::class, "at address {$pixels->address} with rows {$pixels->stride} bytes apart");
})->with([fn () => heldPixels(address: 0), fn () => heldPixels(stride: 119)]);
