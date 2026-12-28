<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A person pressed Escape in a text field. What was typed is still in it.
 */
final readonly class TextCancelled implements PrimitiveMail
{
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
    ) {}

    public function window(): string { return $this->window; }
    public function path(): string { return $this->path; }
    public function uuid(): string { return $this->uuid; }
}
