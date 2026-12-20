<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Image;

/**
 * The pixels a painter of another library drew, as the image a shader painter uploads from. The
 * memory is that painter's and is read once, as the image is uploaded.
 */
final readonly class MaskImage implements Image
{
    public function __construct(
        private int $width,
        private int $height,
        private PixelMemory $memory,
    ) {}

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function format(): PixelFormat
    {
        return PixelFormat::ARGB8888;
    }

    public function memory(): PixelMemory
    {
        return $this->memory;
    }
}
