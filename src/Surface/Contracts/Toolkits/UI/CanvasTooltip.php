<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\Contracts\Drawing\Commands\Rect;

/**
 * The text shown when the pointer rests over a rectangle of a canvas, in points from the canvas's
 * upper-left corner.
 */
final readonly class CanvasTooltip
{
    public function __construct(
        public Rect $rect,
        public string $text,
    ) {}
}
