<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A key that went down on a canvas came up, or was let go of as the canvas lost the keyboard.
 */
final readonly class CanvasKeyReleased implements PrimitiveMail
{
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public Key $key,
        public Modifiers $modifiers,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
