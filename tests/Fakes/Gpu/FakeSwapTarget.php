<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/** A place of the fake driver's: it presents RGBA8 textures of its own device and counts them. */
class FakeSwapTarget implements SwapTarget
{
    public int $presented = 0;

    public function __construct(protected readonly FakeDevice $device) {}

    public function device(): Device
    {
        return $this->device;
    }

    public function format(): TextureFormat
    {
        return TextureFormat::RGBA8;
    }

    public function present(Texture $texture): bool
    {
        if (! $texture instanceof FakeTexture || $texture->device !== $this->device) {
            throw GpuException::anotherDevice();
        }
        if ($texture->format() !== $this->format()) {
            throw GpuException::formatNotPresented($texture->format(), $this->format());
        }
        $this->presented++;

        return true;
    }

    public function release(): void {}
}
