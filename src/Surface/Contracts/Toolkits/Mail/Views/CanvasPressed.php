<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A mouse button went down on a canvas.
 */
final readonly class CanvasPressed implements PrimitiveMail
{
    /**
     * @param float $x in points from the canvas's left edge
     * @param float $y in points from the canvas's upper edge
     * @param int $clicks 1 for a single click, 2 for the second press of a double click, and on
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public float $x,
        public float $y,
        public PointerButton $button,
        public int $clicks,
        public Modifiers $modifiers,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
