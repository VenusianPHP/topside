<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\TextOrderer;
use Surface\Contracts\Typography\Typesetter;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;

/*
| Helpers for the typesetter's and the rasterizer's tests: memory a test writes as literal bytes, as a face or a
| breaker lends it, and readers of single values at chosen places. Every expected number is worked by hand.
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
 * Memory of its own holding $bytes, and its address; the memory lives as long as the CData.
 *
 * @return array{FFI\CData, int}
 */
function heldBytes(string $bytes): array
{
    $ffi = FFI::cdef();
    $memory = $ffi->new('uint8_t['.max(1, strlen($bytes)).']');
    FFI::memcpy($memory, $bytes, strlen($bytes));

    return [$memory, $ffi->cast('uintptr_t', $ffi->cast('uint8_t*', FFI::addr($memory)))->cdata];
}

/** A value of a C type at an address. */
function valueAt(int $address, string $type): int|float
{
    $ffi = FFI::cdef();
    $integer = $ffi->new('uintptr_t');
    $integer->cdata = $address;

    return $ffi->cast("{$type}*", $integer)[0];
}

/** The bytes at an address, copied out. */
function bytesAt(int $address, int $length): string
{
    $ffi = FFI::cdef();
    $integer = $ffi->new('uintptr_t');
    $integer->cdata = $address;

    return $length > 0 ? FFI::string($ffi->cast('uint8_t*', $integer), $length) : '';
}

/** Writes one byte at an address. */
function writeByte(int $address, int $value): void
{
    $ffi = FFI::cdef();
    $integer = $ffi->new('uintptr_t');
    $integer->cdata = $address;
    $ffi->cast('uint8_t*', $integer)[0] = $value;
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
