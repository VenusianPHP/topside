<?php

namespace Surface\Contracts\Images\StateMachines;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Images\ImageStatus;

final class ImageLoaded extends ImageState
{
    public function __construct(int $width, int $height, PixelMemory $memory)
    {
        parent::__construct(ImageStatus::LOADED, $width, $height, $memory);
    }
}
