<?php

namespace Surface\Contracts\Targets;

use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\DrawingSurface;

/** What a frame is presented on. */
interface Target
{
    /** What an engine is handed to draw on: the size in pixels, the scale, what is lent and the formats wanted. Asked again after a resize. */
    public function surface(): DrawingSurface;

    /** Shows a drawn frame: the rects of $response->changed, from its frame. Never called for a dropped frame. */
    public function present(FrameResponse $response): void;
}
