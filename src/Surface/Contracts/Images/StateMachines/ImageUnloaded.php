<?php

namespace Surface\Contracts\Images\StateMachines;

use Surface\Contracts\Images\ImageStatus;

final class ImageUnloaded extends ImageState
{
    public function __construct()
    {
        parent::__construct(ImageStatus::UNLOADED);
    }
}
