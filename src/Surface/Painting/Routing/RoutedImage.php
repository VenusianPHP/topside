<?php

namespace Surface\Painting\Routing;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Image;

/**
 * An image as it arrived on the painting side of a route: the sender's address on a thread, or a
 * shared memory copy on a worker process, which this object keeps mapped while it lives.
 */
final readonly class RoutedImage implements Image
{
    public function __construct(
        private int $width,
        private int $height,
        private PixelFormat $format,
        private PixelMemory $memory,
        private ?SharedPixelBuffer $shared = null,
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

    public function shared(): ?SharedPixelBuffer
    {
        return $this->shared;
    }
}
