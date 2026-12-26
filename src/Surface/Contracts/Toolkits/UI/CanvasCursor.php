<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\Contracts\Drawing\Commands\Rect;

/**
 * The pointer's look over a rectangle of a canvas, in points from the canvas's upper-left corner.
 */
final readonly class CanvasCursor
{
    public function __construct(
        public Rect $rect,
        public Cursor $cursor,
    ) {}
}
