<?php

namespace Surface\Images;

use Closure;
use Surface\Contracts\Images\ImageException;
use Surface\Contracts\Images\PixelConverter;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/**
 * An image over pixels that are held in memory, and what was converted from them, kept for as long as it lives: the
 * same call answers the same memory. The converter is asked for only when the pixels are not what was asked.
 */
class HeldImage implements Image
{
    /** @var array<string, PixelMemory> By format and part. */
    private array $converted = [];

    /**
     * @param Closure(): PixelConverter $converter
     *
     * @throws ImageException When the pixels are not in one of the four formats, a side is not 1 to 65535 pixels, or
     *                        the address or the stride cannot be theirs.
     */
    public function __construct(private readonly PixelMemory $pixels, private readonly Closure $converter)
    {
        if (! self::holds($pixels->format)) {
            throw ImageException::formatNotHeld($pixels->format);
        }
        if ($pixels->width < 1 || $pixels->height < 1 || $pixels->width > 65535 || $pixels->height > 65535) {
            throw ImageException::sizeOutside($pixels->width, $pixels->height);
        }
        if ($pixels->address === 0 || $pixels->stride < $pixels->width * 4) {
            throw ImageException::notMemory($pixels);
        }
    }

    /** Whether an image's pixels can lie in this format: one of the four 32-bit formats FormatSpec names. */
    public static function holds(FormatSpec $format): bool
    {
        foreach ([FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Premultiplied(), FormatSpec::bgra8Straight(), FormatSpec::rgba8Straight()] as $held) {
            if ($format->equals($held)) {
                return true;
            }
        }

        return false;
    }

    /**
     * An image over a copy of this one's pixels, in the same format.
     *
     * @throws ImageException When the memory for it cannot be had.
     */
    public function copy(): self
    {
        $copy = ($this->converter)()->convert($this->pixels, $this->pixels->format, 0, 0, $this->pixels->width, $this->pixels->height);

        return new self($copy, $this->converter);
    }

    public function size(): array
    {
        return [$this->pixels->width, $this->pixels->height];
    }

    public function pixels(FormatSpec ...$formats): ?PixelMemory
    {
        if ($this->pixels->stride === $this->pixels->width * 4) {
            foreach ($formats as $format) {
                if ($format->equals($this->pixels->format)) {
                    return $this->pixels;
                }
            }
        }

        return $this->converted(0, 0, $this->pixels->width, $this->pixels->height, $formats);
    }

    public function part(int $x, int $y, int $width, int $height, FormatSpec ...$formats): ?PixelMemory
    {
        if ($x < 0 || $y < 0 || $width < 1 || $height < 1 || $x > $this->pixels->width - $width || $y > $this->pixels->height - $height) {
            throw ImageException::partOutside($x, $y, $width, $height, $this->pixels->width, $this->pixels->height);
        }
        if ($width === $this->pixels->width && $height === $this->pixels->height) {
            return $this->pixels(...$formats);
        }

        return $this->converted($x, $y, $width, $height, $formats);
    }

    /**
     * The rect in the first of the formats the converter writes, converted once.
     *
     * @param array<FormatSpec> $formats
     */
    private function converted(int $x, int $y, int $width, int $height, array $formats): ?PixelMemory
    {
        if ($formats === []) {
            return null;
        }
        $converter = ($this->converter)();
        foreach ($formats as $format) {
            if ($converter->converts($this->pixels->format, $format)) {
                return $this->converted["{$format->key()}@{$x},{$y},{$width},{$height}"] ??= $converter->convert($this->pixels, $format, $x, $y, $width, $height);
            }
        }

        return null;
    }
}
