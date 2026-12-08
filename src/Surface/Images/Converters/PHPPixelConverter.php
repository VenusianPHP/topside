<?php

namespace Surface\Images\Converters;

use Surface\Contracts\Images\ImageException;
use Surface\Contracts\Images\PixelConverter;
use Surface\Engines\PixelMemory;
use Surface\Images\HeldImage;
use Surface\NutsAndBolts\FormatSpec;

/**
 * Copies and cuts pixels in the format they are in, each row by the C library's own copy, through ffi. It writes no
 * other format: that reads every pixel, and no pixel is read in PHP.
 */
class PHPPixelConverter implements PixelConverter
{
    use ChecksConversions;

    public function converts(FormatSpec $from, FormatSpec $to): bool
    {
        return HeldImage::holds($from) && $from->equals($to);
    }

    public function convert(PixelMemory $from, FormatSpec $to, int $x, int $y, int $width, int $height): PixelMemory
    {
        $this->checkConversion($from, $to, $x, $y, $width, $height);

        $row = $width * 4;
        $owner = PHPPixels::allocate($row * $height) ?? throw ImageException::noMemory($width, $height);
        $first = $from->address + $y * $from->stride + $x * 4;
        if ($row === $from->stride) {
            $owner->copy(0, $first, $row * $height);
        } else {
            for ($line = 0; $line < $height; $line++) {
                $owner->copy($line * $row, $first + $line * $from->stride, $row);
            }
        }

        return new PixelMemory($owner->address, $width, $height, $row, $to, $owner);
    }
}
