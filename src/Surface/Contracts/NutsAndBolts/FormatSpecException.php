<?php

namespace Surface\Contracts\NutsAndBolts;

use RuntimeException;

/**
 * A format that cannot be what was written: a part its pixel format does not use, a value that would spell the bytes of
 * another, a bit depth with no layout, an unknown name.
 */
class FormatSpecException extends RuntimeException
{
    public static function noLayout(PixelFormat $pixel_format, BitDepth $bit_depth): self
    {
        return new self("The {$pixel_format->value} pixel format has no layout at a bit depth of {$bit_depth->value}.");
    }

    /**
     * @param string $part The part, in words, with its parameter name.
     * @param string $format The format it was given to, in words.
     */
    public static function partNotUsed(string $part, string $format): self
    {
        return new self("A format of {$format} does not use the {$part}.");
    }

    public static function channelOrderNotOfDepth(ChannelOrder $channel_order, BitDepth $bit_depth): self
    {
        $orders = $bit_depth === BitDepth::B32 ? 'RGBA, BGRA, ARGB and ABGR' : 'RGB and BGR';

        return new self("The channel order (channel_order) {$channel_order->name} is not one of a {$bit_depth->value}-bit format, which takes {$orders}.");
    }

    public static function paletteMissing(): self
    {
        return new self('A format of planes needs the palette (palette): each ink of it is one plane.');
    }

    public static function paletteEmpty(): self
    {
        return new self('A palette (palette) needs at least one ink.');
    }

    public static function pagesAcross(): self
    {
        return new self('The page axis (page_axis) of 1-bit vertical pages is VERTICAL. Pages that run across hold the same bytes as 1-bit rows: the format for those bytes is 1-bit rows (MONO_HORIZONTAL).');
    }

    public static function byteOrderWithoutEffect(BitDepth $bit_depth): self
    {
        return new self("The byte order (endianness) of {$bit_depth->value}-bit rows is MSB. LSB is a format of 16-bit rows only.");
    }

    public static function bitOrderWithoutEffect(): self
    {
        return new self('The bit order (bit_order) of 8-bit rows is MSB_FIRST: each pixel is a whole byte.');
    }

    public static function invertedOutsidePlanes(int $position): self
    {
        return new self("The ink at position {$position} of the palette is inverted (inverted), a part of planes only; rows of index codes store the ink's code.");
    }

    public static function codeInPlanes(int $position): self
    {
        return new self("The ink at position {$position} of the palette declares a code (code), a part of rows of index codes only; a plane is found by its ink's position.");
    }

    public static function tooManyInks(int $inks, BitDepth $bit_depth, int $codes): self
    {
        return new self("The palette (palette) holds {$inks} inks and {$bit_depth->value} bits have {$codes} codes: the ink at position {$codes} is the first with none.");
    }

    public static function codeDoesNotFit(int $position, int $code, BitDepth $bit_depth, int $codes): self
    {
        return new self("The ink at position {$position} of the palette has the code (code) {$code}, which does not fit {$bit_depth->value} bits: they hold 0 to ".($codes - 1).'.');
    }

    public static function codeTaken(int $position, int $code, int $holder): self
    {
        return new self("The ink at position {$position} of the palette has the code (code) {$code}, which the ink at position {$holder} has: an ink with no code of its own has its position.");
    }

    /** @param list<string> $names */
    public static function unknownName(string $name, array $names): self
    {
        return new self("No format is named '{$name}'. The names are '".implode("', '", $names)."'.");
    }

    public static function columnsNegative(int $columns): self
    {
        return new self("A run of columns cannot be negative: {$columns} was given.");
    }

    /**
     * @param string $format The format, in words.
     */
    public static function columnsNotWhole(int $columns, int $unit, string $format): self
    {
        return new self("{$columns} columns are not a whole number of the {$unit}-column groups that a format of {$format} addresses.");
    }
}
