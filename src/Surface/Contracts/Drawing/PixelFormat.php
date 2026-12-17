<?php

namespace Surface\Contracts\Drawing;

/**
 * A layout of pixels in memory. The names and their byte order are DRM's fourcc names: from R8 up,
 * each names one little-endian word per pixel, its highest component first. What DRM has no name of
 * its own for says how it differs after an underscore. Color is multiplied by alpha unless the name
 * says it is straight.
 */
enum PixelFormat
{
    /** one bit per pixel, eight pixels a byte, the first pixel in the highest bit */
    case R1;

    /** one bit per pixel, a byte for eight rows of one column, the top row in the lowest bit; pages of eight rows run top to bottom */
    case R1_PAGES;

    /** one byte per pixel */
    case R8;

    /** 16 bits: 5 red, 6 green, 5 blue */
    case RGB565;

    /** RGB565 with its high byte first */
    case RGB565_BE;

    /** 24 bits: 8 each of red, green and blue */
    case RGB888;

    /** 32 bits: 8 unused, then red, green and blue */
    case XRGB8888;

    /** 32 bits: alpha, then red, green and blue */
    case ARGB8888;

    /** 32 bits: 8 unused, then blue, green and red */
    case XBGR8888;

    /** 32 bits: alpha, then blue, green and red */
    case ABGR8888;

    /** ABGR8888 with its color not multiplied by alpha */
    case ABGR8888_STRAIGHT;

    /**
     * The format a DRM four-character code names, as a framebuffer or a scanout states it; null for a
     * code this list has no format for. The code's highest bit says its words are big-endian.
     */
    public static function fromFourcc(int $code): ?self
    {
        return match ($code) {
            0x20203152 => self::R1,
            0x20203852 => self::R8,
            0x36314752 => self::RGB565,
            0x36314752 | 1 << 31 => self::RGB565_BE,
            0x34324752 => self::RGB888,
            0x34325258 => self::XRGB8888,
            0x34325241 => self::ARGB8888,
            0x34324258 => self::XBGR8888,
            0x34324241 => self::ABGR8888,
            default => null,
        };
    }

    /**
     * Whether memory in this format can be read from pixels painted in $painted as they are. A format
     * with an unused byte takes the same format with alpha in that byte: the bytes are the same, and
     * one of them is ignored.
     */
    public function accepts(PixelFormat $painted): bool
    {
        return ($this === $painted) || match ($this) {
            self::XRGB8888 => $painted === self::ARGB8888,
            self::XBGR8888 => $painted === self::ABGR8888,
            default => false,
        };
    }

    /**
     * The bits of a pixel that hold color.
     */
    public function colorBits(): int
    {
        return match ($this) {
            self::R1, self::R1_PAGES => 1,
            self::R8 => 8,
            self::RGB565, self::RGB565_BE => 16,
            default => 24,
        };
    }

    /**
     * The bits a pixel takes in memory, used or not.
     */
    public function bits(): int
    {
        return match ($this) {
            self::R1, self::R1_PAGES => 1,
            self::R8 => 8,
            self::RGB565, self::RGB565_BE => 16,
            self::RGB888 => 24,
            default => 32,
        };
    }

    public function hasAlpha(): bool
    {
        return match ($this) {
            self::ARGB8888, self::ABGR8888, self::ABGR8888_STRAIGHT => true,
            default => false,
        };
    }

    /**
     * The columns and the rows of pixels that share a byte, which can only be written together.
     *
     * @return array{int, int}
     */
    public function block(): array
    {
        return match ($this) {
            self::R1 => [8, 1],
            self::R1_PAGES => [1, 8],
            default => [1, 1],
        };
    }
}
