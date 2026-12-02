<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Contracts\Targets\MuxException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

describe('MuxException', function (): void {
    it('names both formats of a pair the driver does not mux', function (): void {
        $from = FormatSpec::bgra8Premultiplied();
        $to = new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16);

        $refusal = MuxException::pairNotMuxed($from, $to);

        expect($refusal)->toBeInstanceOf(RuntimeException::class)
            ->and($refusal->getMessage())->toBe("This muxer does not mux from '{$from->describe()}' to '{$to->describe()}'.");
    });

    it('names a format the driver does not hold', function (): void {
        $format = new FormatSpec(PixelFormat::ROW_MAJOR, BitDepth::B16);

        expect(MuxException::formatNotHeld($format)->getMessage())->toBe("This muxer does not hold '{$format->describe()}'.");
    });

    it('names a size under one pixel', function (): void {
        expect(MuxException::sizeUnderOnePixel(0, 64)->getMessage())
            ->toBe('An image of 0 by 64 pixels cannot be made: its width and its height are one pixel or more.');
    });

    it('names a rect that is empty or outside, and the image', function (): void {
        expect(MuxException::rectOutside([4, 4, 0, 2], 128, 64)->getMessage())
            ->toBe('The rect [4, 4, 0, 2] is empty or lies outside the image of 128 by 64 pixels.');
    });

    it('names a point outside, and the image', function (): void {
        expect(MuxException::pointOutside(128, 0, 128, 64)->getMessage())
            ->toBe('The point (128, 0) is outside the image of 128 by 64 pixels.');
    });

    it('names both sizes of two images that differ', function (): void {
        $format = FormatSpec::bgra8Premultiplied();
        $source = new PixelMemory(0, 320, 480, 1280, $format, new stdClass());
        $target = new PixelMemory(0, 128, 64, 512, $format, new stdClass());

        $refusal = MuxException::sizesDiffer($source, $target);

        expect($refusal)->toBeInstanceOf(RuntimeException::class)
            ->and($refusal->getMessage())->toBe('The source is 320 by 480 pixels and the target is 128 by 64: mux() writes between two images of one size.');
    });
});
