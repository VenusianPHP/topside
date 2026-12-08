<?php

namespace Surface\Graphics\Drivers\C;

use DrawImage;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/**
 * The c driver's image: the store's own, which the store keeps and hands to a reader, counted here as an Image. It
 * holds the image it was made for and answers for its pixels from it; the size the store keeps is that image's.
 */
class CImage extends DrawImage implements Image
{
    public function __construct(private readonly Image $image)
    {
        parent::__construct(...$image->size());
    }

    public function pixels(FormatSpec ...$formats): ?PixelMemory
    {
        return $this->image->pixels(...$formats);
    }

    public function part(int $x, int $y, int $width, int $height, FormatSpec ...$formats): ?PixelMemory
    {
        return $this->image->part($x, $y, $width, $height, ...$formats);
    }
}
