<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * The pointer went off the part of a canvas that shows. While a button that went down on the canvas is
 * held, its moves and its release still follow.
 */
final readonly class CanvasLeft implements PrimitiveMail
{
    /**
     * @param float $x in points from the canvas's left edge
     * @param float $y in points from the canvas's upper edge
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public float $x,
        public float $y,
        public Modifiers $modifiers,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
