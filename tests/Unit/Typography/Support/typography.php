<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\TextOrderer;
use Surface\Contracts\Typography\Typesetter;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Font;
use Venusian\Topside\Tests\Fakes\HeldMemory;
use Venusian\Topside\Tests\Fakes\Typography\BlankFace;
use Venusian\Topside\Tests\Fakes\Typography\BlankFaceDriver;
use Venusian\Topside\Tests\Fakes\Typography\CharShaper;
use Venusian\Topside\Tests\Fakes\Typography\CharShaperDriver;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalog;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalogDriver;
use Venusian\Topside\Tests\Fakes\Typography\HeldTypesetter;
use Venusian\Topside\Tests\Fakes\Typography\SpaceLineBreakerDriver;

/*
| Helpers for the typesetter's, the rasterizer's and the paragraphs' tests: memory a test writes as literal bytes, as a
| face or a breaker lends it, readers of single values at chosen places, and a core that sets paragraphs over fakes. Every expected number is worked by hand.
*/

/** The rasterizer the manager makes for the driver named. */
function rasterizer(string $driver): Rasterizer
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }

    return app('typography.rasterizers')->driver($driver);
}

/** The line breaker the manager makes for the driver named. */
function lineBreaker(string $driver): LineBreaker
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }

    return app('typography.breakers')->driver($driver)->breaker();
}

/** The text orderer the manager makes for the driver named. */
function textOrderer(string $driver): TextOrderer
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }

    return app('typography.orderers')->driver($driver)->orderer();
}

/** The typesetter the manager makes for the driver named, its rasterizer the same driver's. */
function typesetter(string $driver): Typesetter
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    topside(['typography' => ['typesetter' => $driver, 'rasterizer' => $driver]]);

    return app('typography.typesetters')->driver();
}

/**
 * Memory of its own holding $bytes, and its address.
 *
 * @return array{HeldMemory, int}
 */
function heldBytes(string $bytes): array
{
    $memory = new HeldMemory($bytes);

    return [$memory, $memory->address];
}

/** A value of a C type at an address. */
function valueAt(int $address, string $type): int|float
{
    [$format, $bytes] = match ($type) {
        'uint8_t' => ['C', 1],
        'uint16_t' => ['S', 2],
        'uint32_t' => ['L', 4],
        'int32_t' => ['l', 4],
        'double' => ['d', 8],
    };

    return unpack($format, bytesAt($address, $bytes))[1];
}

/** The bytes at an address, copied out. */
function bytesAt(int $address, int $length): string
{
    return HeldMemory::read($address, $length);
}

/** Writes one byte at the address of memory a test holds. */
function writeByte(int $address, int $value): void
{
    HeldMemory::write($address, chr($value));
}

/**
 * An outline as a face lends it, from its bytes: points of two 16-bit coordinates, 4 bytes apart; tags 1 on the
 * curve, 0 a quadratic control point and 2 a cubic one, read through 3; contour ends of 16 bits.
 */
function lentOutline(int $points, int $contours, string $xy, string $tags, string $ends, FillRule $rule = FillRule::NON_ZERO): OutlineMemory
{
    [$xyMemory, $xyAt] = heldBytes($xy);
    [$tagMemory, $tagAt] = heldBytes($tags);
    [$endMemory, $endAt] = heldBytes($ends);

    return new OutlineMemory($points, $contours, $xyAt, 4, 2, $tagAt, 3, 1, 0, 2, $endAt, 2, 1000, $rule, (object) ['memory' => [$xyMemory, $tagMemory, $endMemory]]);
}

/** The square from (100, 0) to (900, 800) of a 1000-unit em: one contour of four points on the curve. */
function squareOutline(FillRule $rule = FillRule::NON_ZERO): OutlineMemory
{
    return lentOutline(4, 1, pack('s8', 100, 0, 900, 0, 900, 800, 100, 800), "\x01\x01\x01\x01", pack('S', 3), $rule);
}

/** A face's pixels, one byte each, from their bytes, $width a row, as a face lends them. */
function lentPixels(string $bytes, int $width, int $left, int $top, int $full): GlyphMask
{
    [$memory, $at] = heldBytes($bytes);

    return new GlyphMask($at, $width, intdiv(strlen($bytes), $width), $width, $left, $top, MaskDepth::ONE_BYTE, $full, (object) ['memory' => $memory]);
}

/** The byte of coverage at column $x, row $y of a mask; $channel picks one of a pixel's four bytes. */
function pixelAt(GlyphMask $mask, int $x, int $y, int $channel = 0): int
{
    return valueAt($mask->address + $y * $mask->stride + $x * $mask->depth->value + $channel, 'uint8_t');
}

/** A mask's place and size: [left, top, width, height]. @return array{int, int, int, int} */
function maskBox(GlyphMask $mask): array
{
    return [$mask->left, $mask->top, $mask->width, $mask->height];
}

/** Break points for a text, from one byte for each of its bytes. */
function breakPoints(string $bytes): BreakMemory
{
    [$memory, $at] = heldBytes($bytes);

    return new BreakMemory($at, strlen($bytes), (object) ['memory' => $memory]);
}

/**
 * A core whose managers give these fakes, with topside's own typesetter, rasterizer and text orderer of $driver.
 *
 * @param array<string, array{FontSource, list<array{int, int}>, FontRequest}> $catalog the catalog's faces, by family
 * @param array<string, BlankFace> $faces by source key
 * @param list<string> $ligatures
 */
function paragraphApp(string $driver, array $catalog = [], array $faces = [], array $ligatures = [], int $kept = 512): CharShaper
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    topside(['typography' => [
        'catalog' => 'fake', 'shaper' => 'chars', 'face' => 'blank', 'breaker' => 'space',
        'typesetter' => 'held', 'rasterizer' => $driver, 'orderer' => $driver, 'kept' => $kept,
    ]]);
    $fake = new FakeCatalog();
    if ($catalog !== []) {
        $fake->faces = $catalog;
    }
    $advances = ['Sans' => 10.0, 'Han' => 20.0, 'Bits' => 8.0, 'Wide' => 30.0, 'Flat' => 0.0];
    $shaped = [];
    foreach ($fake->faces as $family => [$source, $ranges]) {
        $shaped[$source->key()] = [$ranges, $advances[$family] ?? 10.0];
    }
    $shaper = new CharShaper($shaped, $ligatures);
    app('typography.catalogs')->extend('fake', fn () => new FakeCatalogDriver($fake));
    app('typography.shapers')->extend('chars', fn () => new CharShaperDriver($shaper));
    app('typography.faces')->extend('blank', fn () => new BlankFaceDriver(null, $faces));
    app('typography.breakers')->extend('space', fn () => new SpaceLineBreakerDriver());
    app('typography.typesetters')->extend('held', fn () => new HeldTypesetter(app('typography.typesetters')->driver($driver)));

    return $shaper;
}

/** @return list<array{int, float, float}> Each glyph of the run: its number, and its origin's x and y. */
function placedGlyphs(GlyphRun $run): array
{
    $m = $run->memory();
    $glyphs = [];
    for ($i = 0; $i < $m->count; $i++) {
        $glyphs[] = [valueAt($m->glyphs + 4 * $i, 'uint32_t'), valueAt($m->positions + 16 * $i, 'double'), valueAt($m->positions + 16 * $i + 8, 'double')];
    }

    return $glyphs;
}

/** Each line's glyph numbers, as characters, run by run in the order they are drawn. */
function drawnText(array $lines): array
{
    return array_map(
        static fn ($line): array => array_map(
            static fn (GlyphRun $run): string => implode('', array_map(static fn (array $g): string => $g[0] === 0 ? '?' : mb_chr($g[0], 'UTF-8'), placedGlyphs($run))),
            $line->runs,
        ),
        $lines,
    );
}

function sans(float $size = 16.0): Font
{
    return new Font(new FontRequest(['Sans']), $size);
}
