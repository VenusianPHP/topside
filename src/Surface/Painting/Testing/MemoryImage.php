<?php

namespace Surface\Painting\Testing;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Image;

/**
 * Simple value-backed Image implementation for painting scenes and tests.
 */
final readonly class MemoryImage implements Image
{
    public function __construct(
        private int $width,
        private int $height,
        private PixelFormat $format,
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
        return $this->format;
    }

    public function memory(): PixelMemory
    {
        return $this->memory;
    }
}
