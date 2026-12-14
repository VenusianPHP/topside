<?php

namespace Venusian\Topside\Tests\Fixtures\Images;

use Surface\Images\DecodedImage;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Images\StateMachines\ImageLoaded;

/**
 * Decodes nothing: it answers a 32 x 32 image at an address nothing reads.
 */
class TestDecodedImage extends DecodedImage
{
    protected function decode(): ?ImageLoaded
    {
        return new ImageLoaded(32, 32, new PixelMemory(0x1000, 128));
    }

    protected function free(): void
    {
    }
}
