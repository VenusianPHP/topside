<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * The pointer moved over a canvas, or anywhere while a button that went down on the canvas is held.
 */
final readonly class CanvasMoved implements PrimitiveMail
{
    /**
     * @param float $x in points from the canvas's left edge
     * @param float $y in points from the canvas's upper edge
     * @param list<PointerButton> $buttons the buttons held that went down on the canvas
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public float $x,
        public float $y,
        public array $buttons,
        public Modifiers $modifiers,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
