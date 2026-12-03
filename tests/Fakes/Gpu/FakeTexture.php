<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\TextureFormat;

/** A texture the fake device made. */
class FakeTexture implements Texture
{
    public bool $released = false;

    public function __construct(
        public readonly FakeDevice $device,
        protected readonly int $width,
        protected readonly int $height,
        protected readonly TextureFormat $format,
        public readonly int $samples = 1,
    ) {}

    public function size(): array
    {
        return [$this->width, $this->height];
    }

    public function format(): TextureFormat
    {
        return $this->format;
    }

    public function release(): void
    {
        $this->released = true;
    }
}
