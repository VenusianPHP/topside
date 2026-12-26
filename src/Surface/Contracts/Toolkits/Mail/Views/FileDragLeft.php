<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A drag that carries files went off a primitive that accepts them, or ended over it with nothing dropped.
 */
final readonly class FileDragLeft implements PrimitiveMail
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
