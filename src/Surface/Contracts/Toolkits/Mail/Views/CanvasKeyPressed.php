<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A key went down while a canvas had the keyboard focus.
 */
final readonly class CanvasKeyPressed implements PrimitiveMail
{
    /**
     * @param bool $repeat whether the system pressed it again because it is held down
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public Key $key,
        public Modifiers $modifiers,
        public bool $repeat,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
