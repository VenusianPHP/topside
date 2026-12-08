<?php

namespace Surface\Contracts\Graphics;

use Surface\Contracts\NutsAndBolts\Image;
use Surface\Contracts\NutsAndBolts\ImageSampling;

/**
 * A reader that draws images, beside PictureReader: a reader that draws them implements both. A picture replayed onto
 * a reader that is not one passes its images over and makes every other call.
 */
interface ImageReader
{
    /**
     * An image, as Painter::image() took it.
     *
     * @param array{int, int, int, int}|null $part x, y, width, height in the image's pixels; null for the whole image
     */
    public function image(Image $image, float $opacity, ?ImageSampling $sampling, ?array $part): void;
}
