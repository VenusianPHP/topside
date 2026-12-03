<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\TextureFormat;

/** A place that records each texture it is told to present, and answers what a test sets: false is a place with no image to give. */
class FakeRecordingSwapTarget implements SwapTarget
{
    /** @var list<Texture> */
    public array $presented = [];

    public bool $hasImage = true;

    public function device(): Device
    {
        return new FakeDevice();
    }

    public function format(): TextureFormat
    {
        return TextureFormat::RGBA8;
    }

    public function present(Texture $texture): bool
    {
        $this->presented[] = $texture;

        return $this->hasImage;
    }

    public function release(): void {}
}
