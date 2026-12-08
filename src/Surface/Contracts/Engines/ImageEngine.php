<?php

namespace Surface\Contracts\Engines;

/** An engine that draws images: what an Engine implements as well. Its reader is an ImageReader. */
interface ImageEngine
{
    /** Yes to IMAGES. An image that needs what it says no to is left out, but for SAMPLING, which is a hint. */
    public function supportsImages(ImageCapability $capability): bool;
}
