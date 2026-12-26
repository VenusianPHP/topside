<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A mouse button that went down on a canvas came up, on the canvas or off it: off it, the position is
 * negative or past the canvas's size.
 */
final readonly class CanvasReleased implements PrimitiveMail
{
    /**
     * @param float $x in points from the canvas's left edge
     * @param float $y in points from the canvas's upper edge
     * @param int $clicks the count its press had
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
