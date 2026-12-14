<?php

namespace Surface\Contracts\Images\StateMachines;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Images\ImageStatus;

abstract class ImageState
{
    public readonly ImageStatus $status;
    public readonly int $width;
    public readonly int $height;
    public readonly PixelMemory $memory;

    public function __construct(
        ImageStatus $status,
        int $width = 0,
        int $height = 0,
        ?PixelMemory $memory = null,
    ) {
        $this->status = $status;
        $this->width = $width;
        $this->height = $height;
        $this->memory = $memory ?? new PixelMemory(0, 0);
    }
}
