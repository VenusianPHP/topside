<?php

namespace Surface\Contracts\Images;

use Surface\Contracts\Drawing\Commands\Image;

/**
 * An image file decoded by a library into premultiplied ARGB8888 the library owns.
 */
interface DecodedImage extends Image
{
    public function status(): ImageStatus;

    /**
     * The file it was decoded from, resolved.
     */
    public function path(): string;

    /**
     * Frees the pixels. A released image answers a size of 0 and address 0, and is never loaded again.
     */
    public function release(): static;
}
