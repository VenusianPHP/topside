<?php

namespace Surface\Contracts\Targets;

use RuntimeException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/**
 * What a muxer cannot do: a pair of formats it does not mux, two images that differ in size, an image of a format it
 * does not hold or of no pixels, a rect or a point outside an image.
 */
class MuxException extends RuntimeException
{
    public static function pairNotMuxed(FormatSpec $from, FormatSpec $to): self
    {
        return new self("This muxer does not mux from '{$from->describe()}' to '{$to->describe()}'.");
    }

    public static function formatNotHeld(FormatSpec $format): self
    {
        return new self("This muxer does not hold '{$format->describe()}'.");
    }

    public static function sizeUnderOnePixel(int $width, int $height): self
    {
        return new self("An image of {$width} by {$height} pixels cannot be made: its width and its height are one pixel or more.");
    }

    /** @param array{int, int, int, int} $rect x, y, width, height */
    public static function rectOutside(array $rect, int $width, int $height): self
    {
        return new self('The rect ['.implode(', ', $rect)."] is empty or lies outside the image of {$width} by {$height} pixels.");
    }

    public static function pointOutside(int $x, int $y, int $width, int $height): self
    {
        return new self("The point ({$x}, {$y}) is outside the image of {$width} by {$height} pixels.");
    }

    public static function sizesDiffer(PixelMemory $source, PixelMemory $target): self
    {
        return new self("The source is {$source->width} by {$source->height} pixels and the target is {$target->width} by {$target->height}: mux() writes between two images of one size.");
    }
}
