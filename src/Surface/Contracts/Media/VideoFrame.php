<?php

namespace Surface\Contracts\Media;

use Closure;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Image;

/**
 * One picture of a video. Its memory is its own for as long as anything holds it, a recording
 * included, and is given back to the library when it is let go.
 */
final class VideoFrame implements Image
{
    /**
     * @param float $time seconds from the start of the source
     * @param Closure(): void $giveBack gives the memory back to the library
     */
    public function __construct(
        private readonly int $width,
        private readonly int $height,
        private readonly PixelMemory $memory,
        private readonly float $time,
        private readonly Closure $giveBack,
        private readonly PixelFormat $format = PixelFormat::ARGB8888,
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

    public function time(): float
    {
        return $this->time;
    }

    // Two frames over one memory would give it back twice.
    private function __clone() {}

    public function __destruct()
    {
        ($this->giveBack)();
    }
}
