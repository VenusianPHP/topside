<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A person entered text on a canvas: what they typed, as the system finished composing it.
 */
final readonly class CanvasTextEntered implements PrimitiveMail
{
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public string $text,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
