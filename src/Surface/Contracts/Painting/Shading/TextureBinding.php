<?php

namespace Surface\Contracts\Painting\Shading;

use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ImageFilter;

/**
 * A texture a draw binds, with how it is read between its pixels and past its edge. A texture given
 * to a draw bare is read smooth and held at its edge.
 */
final readonly class TextureBinding
{
    public function __construct(
        public Image|Texture $texture,
        public ImageFilter $filter = ImageFilter::BILINEAR,
        public Spread $spread = Spread::PAD,
    ) {}
}
