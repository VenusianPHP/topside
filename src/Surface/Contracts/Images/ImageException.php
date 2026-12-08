<?php

namespace Surface\Contracts\Images;

use RuntimeException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/**
 * Every refusal of an image and of what makes one: pixels that cannot be held, a part that is not inside its image, a
 * pair of formats that is not converted, memory that cannot be had, a file that is not opened or decoded, a driver that
 * is not registered.
 */
class ImageException extends RuntimeException
{
    public static function formatNotHeld(FormatSpec $format): self
    {
        return new self("An image does not hold '{$format->describe()}': its pixels are 32-bit rows, RGBA or BGRA, straight or premultiplied, top row first.");
    }

    public static function sizeOutside(int $width, int $height): self
    {
        return new self("An image of {$width} by {$height} pixels cannot be held: each side is 1 to 65535 pixels.");
    }

    public static function notMemory(PixelMemory $pixels): self
    {
        return new self("An image cannot be held at address {$pixels->address} with rows {$pixels->stride} bytes apart: the address is not 0, and a row of {$pixels->width} pixels is ".($pixels->width * 4).' bytes.');
    }

    public static function partOutside(int $x, int $y, int $width, int $height, int $image_width, int $image_height): self
    {
        return new self("The part [{$x}, {$y}, {$width}, {$height}] is empty or lies outside the image of {$image_width} by {$image_height} pixels.");
    }

    public static function pairNotConverted(FormatSpec $from, FormatSpec $to): self
    {
        return new self("This converter does not convert from '{$from->describe()}' to '{$to->describe()}'.");
    }

    public static function noMemory(int $width, int $height): self
    {
        return new self("There is no memory for an image of {$width} by {$height} pixels.");
    }

    public static function notOpened(string $path): self
    {
        return new self("There is no file that can be read at '{$path}'.");
    }

    public static function notDecoded(string $decoder, string $path, string $reason = ''): self
    {
        return new self("The {$decoder} image decoder reads no image from '{$path}'".($reason === '' ? '.' : ": {$reason}."));
    }

    /**
     * The refusal of a manager asked for a driver no package registered.
     *
     * @param list<string> $registered
     */
    public static function notRegistered(string $role, string $driver, array $registered): self
    {
        return new self("No {$role} driver is registered as '{$driver}'. Registered: ".implode(', ', $registered).'.');
    }

    /**
     * The refusal of a manager whose config names no driver.
     *
     * @param list<string> $registered
     */
    public static function noDriverNamed(string $role, string $key, array $registered): self
    {
        return new self("No {$role} driver is named in {$key}. Registered: ".implode(', ', $registered).'.');
    }
}
