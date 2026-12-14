<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * A transformed image painted as a repeating, reflecting, or padded source.
 */
final readonly class ImagePattern implements Source
{
    public function __construct(
        public Image $image,
        public Matrix $matrix,
        public Spread $spread = Spread::PAD,
        public ImageFilter $filter = ImageFilter::BILINEAR,
    ) {}
}
