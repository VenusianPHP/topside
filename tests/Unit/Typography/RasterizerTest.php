<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Rasterizers\CRasterizer;
use Surface\Typography\Rasterizers\PHPRasterizer;
use Surface\Typography\Rasterizers\RasterizerManager;

/*
| The rasterizer's four calls, the same cases for the c and the php driver: coverage by exact area under each fill
| rule and at each phase, a face's pixels enlarged to a scale, and coverage added into an image. Each expected value
| is worked by hand from the outline or the pixels.
*/

dataset('rasterizers', ['php', 'c']);

it('is registered under its name and its class, and gives what typography.rasterizer names', function (): void {
    expect(app('typography.rasterizers'))->toBeInstanceOf(RasterizerManager::class)
        ->and(app(RasterizerManager::class))->toBe(app('typography.rasterizers'))
        ->and(config('typography.rasterizer'))->toBe('auto')
        ->and(app('typography.rasterizers')->driver('php'))->toBeInstanceOf(PHPRasterizer::class);
});

it('is the c one by its name, and by auto where the letters extension is loaded', function (): void {
    expect(rasterizer('c'))->toBeInstanceOf(CRasterizer::class)
        ->and(rasterizer('auto'))->toBeInstanceOf(CRasterizer::class);
});

it('covers a square whole pixels at phase 0', function (string $driver): void {
    // 100 to 900 by 0 to 800 of a 1000-unit em, at 10 pixels to the em: x 1 to 9, y -8 to 0, y down.
    $mask = rasterizer($driver)->cover(squareOutline(), 10.0, 0);

    expect(maskBox($mask))->toBe([1, -8, 8, 8])
        ->and([$mask->depth, $mask->full, $mask->stride])->toBe([MaskDepth::ONE_BYTE, 255, 8])
        ->and([pixelAt($mask, 0, 0), pixelAt($mask, 7, 7), pixelAt($mask, 3, 4)])->toBe([255, 255, 255]);
})->with('rasterizers');

it('covers half of each edge pixel at phase 2', function (string $driver): void {
    // Moved half a pixel right: x 1.5 to 9.5, so 9 pixels from 1, the first and last half covered.
    $mask = rasterizer($driver)->cover(squareOutline(), 10.0, 2);

    expect(maskBox($mask))->toBe([1, -8, 9, 8])
        ->and([pixelAt($mask, 0, 3), pixelAt($mask, 1, 3), pixelAt($mask, 7, 3), pixelAt($mask, 8, 3)])->toBe([128, 255, 255, 128]);
})->with('rasterizers');

it('covers a triangle by the area under its long side', function (string $driver): void {
    // (0, 0), (1000, 0), (0, 1000) at 2 pixels to the em: y down it is (0, 0), (2, 0), (0, -2), its long side x = 2 + y.
    // Row -1 to 0: x from 0 to 1 + (y + 1): pixel 0 whole, pixel 1 half. Row -2 to -1: pixel 0 half, pixel 1 none.
    $triangle = lentOutline(3, 1, pack('s6', 0, 0, 1000, 0, 0, 1000), "\x01\x01\x01", pack('S', 2));
    $mask = rasterizer($driver)->cover($triangle, 2.0, 0);

    expect(maskBox($mask))->toBe([0, -2, 2, 2])
        ->and([pixelAt($mask, 0, 0), pixelAt($mask, 1, 0), pixelAt($mask, 0, 1), pixelAt($mask, 1, 1)])->toBe([128, 0, 255, 128]);
})->with('rasterizers');

it('fills by the outline\'s own rule', function (string $driver): void {
    // The square drawn twice winds twice round its inside: filled by the non-zero rule, empty by the even-odd one.
    $twice = static fn (FillRule $rule) => lentOutline(8, 2, pack('s16', 100, 0, 900, 0, 900, 800, 100, 800, 100, 0, 900, 0, 900, 800, 100, 800), str_repeat("\x01", 8), pack('S2', 3, 7), $rule);

    expect(pixelAt(rasterizer($driver)->cover($twice(FillRule::NON_ZERO), 10.0, 0), 3, 3))->toBe(255)
        ->and(rasterizer($driver)->cover($twice(FillRule::EVEN_ODD), 10.0, 0))->toBeNull();
})->with('rasterizers');

it('answers null for an outline of no points', function (string $driver): void {
    expect(rasterizer($driver)->cover(lentOutline(0, 0, '', '', ''), 10.0, 0))->toBeNull();
})->with('rasterizers');

it('reads a quadratic contour with no point on the curve', function (string $driver): void {
    // Four control points round the square's corners: the curve passes through the midpoints of its sides, so it
    // covers the square's middle and none of its corners.
    $round = lentOutline(4, 1, pack('s8', 100, 0, 900, 0, 900, 800, 100, 800), "\x00\x00\x00\x00", pack('S', 3));
    $mask = rasterizer($driver)->cover($round, 10.0, 0);

    expect(maskBox($mask))->toBe([1, -8, 8, 8])
        ->and([pixelAt($mask, 3, 3), pixelAt($mask, 4, 4), pixelAt($mask, 0, 0), pixelAt($mask, 7, 7)])->toBe([255, 255, 0, 0]);
})->with('rasterizers');

it('refuses an outline its layout does not hold', function (string $driver, OutlineMemory|Closure $outline, string $message): void {
    $rasterizer = rasterizer($driver);

    expect(fn () => $rasterizer->cover($outline instanceof Closure ? $outline() : $outline, 10.0, 0))
        ->toThrow(TypographyException::class, $message);
})->with('rasterizers')->with([
    'a tag none of the three' => [fn () => lentOutline(2, 1, pack('s4', 0, 0, 10, 10), "\x01\x03", pack('S', 1)), 'is none of the three'],
    'ends that do not reach the last point' => [fn () => lentOutline(3, 1, pack('s6', 0, 0, 10, 0, 0, 10), "\x01\x01\x01", pack('S', 1)), 'ends rise one contour after another'],
    'one cubic control point' => [fn () => lentOutline(3, 1, pack('s6', 0, 0, 10, 0, 0, 10), "\x01\x02\x01", pack('S', 2)), 'do not make segments'],
]);

it('refuses a phase that is not 0 to 3 quarters and pixels to the em that are not above 0', function (string $driver): void {
    $rasterizer = rasterizer($driver);

    expect(fn () => $rasterizer->cover(squareOutline(), 10.0, 4))->toThrow(TypographyException::class)
        ->and(fn () => $rasterizer->cover(squareOutline(), 0.0, 0))->toThrow(TypographyException::class)
        ->and(fn () => $rasterizer->cover(squareOutline(), NAN, 0))->toThrow(TypographyException::class);
})->with('rasterizers');

it('brings a face\'s pixels to full coverage at 255', function (string $driver): void {
    // A 4-bit face's full is 15: 15 is (15 * 255 + 7) / 15 = 255, 8 is (8 * 255 + 7) / 15 = 136.
    $mask = rasterizer($driver)->enlarge(lentPixels("\x0f\x08", 2, 0, -1, 15), 1.0);

    expect(maskBox($mask))->toBe([0, -1, 2, 1])
        ->and([$mask->full, pixelAt($mask, 0, 0), pixelAt($mask, 1, 0)])->toBe([255, 255, 136]);
})->with('rasterizers');

it('lays each font pixel over the device pixels whose centers fall in its square', function (string $driver): void {
    // At 1.5, font pixels 0 to 2 across are device 0 to 3, and the centers 0.5, 1.5 and 2.5 fall in font pixels 0, 1
    // and 1; font row -1 is device rows -2 and -1, both of whose centers fall in it.
    $mask = rasterizer($driver)->enlarge(lentPixels("\x0f\x08", 2, 0, -1, 15), 1.5);

    expect(maskBox($mask))->toBe([0, -2, 3, 2])
        ->and([pixelAt($mask, 0, 0), pixelAt($mask, 1, 0), pixelAt($mask, 2, 0), pixelAt($mask, 0, 1), pixelAt($mask, 2, 1)])->toBe([255, 136, 136, 255, 136]);
})->with('rasterizers');

it('answers null for pixels none of which is covered', function (string $driver): void {
    expect(rasterizer($driver)->enlarge(lentPixels("\x00\x00", 2, 0, -1, 255), 2.0))->toBeNull();
})->with('rasterizers');

it('adds coverage into an image, held at full', function (string $driver): void {
    $rasterizer = rasterizer($driver);
    $image = $rasterizer->image(3, 2, MaskDepth::ONE_BYTE);
    $coverage = lentPixels("\xc8\x64", 2, 0, 0, 255);

    $rasterizer->add($image, $coverage, 1, 1);
    $rasterizer->add($image, $coverage, 1, 1);

    // 200 twice is held at 255; 100 twice is 200. Nothing else is written.
    expect(maskBox($image))->toBe([0, 0, 3, 2])
        ->and([pixelAt($image, 1, 1), pixelAt($image, 2, 1), pixelAt($image, 0, 1), pixelAt($image, 1, 0)])->toBe([255, 200, 0, 0]);
})->with('rasterizers');

it('writes each byte of an image of four bytes a pixel, and passes over pixels outside it', function (string $driver): void {
    $rasterizer = rasterizer($driver);
    $image = $rasterizer->image(2, 1, MaskDepth::FOUR_BYTES);

    $rasterizer->add($image, lentPixels("\x64\x32", 2, -1, 0, 255), 1, 0);

    // The coverage's left of -1 from pixel 1 puts its first pixel at 0 and its second at 1.
    expect([$image->stride, $image->depth])->toBe([8, MaskDepth::FOUR_BYTES])
        ->and([pixelAt($image, 0, 0, 0), pixelAt($image, 0, 0, 3), pixelAt($image, 1, 0, 0), pixelAt($image, 1, 0, 3)])->toBe([100, 100, 50, 50]);

    $rasterizer->add($image, lentPixels("\x64\x32", 2, 5, 5, 255), 0, 0);

    expect([pixelAt($image, 0, 0), pixelAt($image, 1, 0)])->toBe([100, 50]);
})->with('rasterizers');

it('answers an image of no pixels', function (string $driver): void {
    $image = rasterizer($driver)->image(0, 0, MaskDepth::ONE_BYTE);

    expect([$image->width, $image->height])->toBe([0, 0])
        ->and($image)->toBeInstanceOf(GlyphMask::class);
})->with('rasterizers');
