<?php

namespace Surface\Contracts\Painting\StateMachines;

use Surface\Contracts\Painting\PaintingStatus;

final class PainterUnprepared extends PainterState
{
    public function __construct()
    {
        parent::__construct(PaintingStatus::UNPREPARED);
    }
}
