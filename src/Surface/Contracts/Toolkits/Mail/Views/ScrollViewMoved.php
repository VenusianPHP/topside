<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

final readonly class ScrollViewMoved implements PrimitiveMail
{
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public int $x,
        public int $y,
        public int $width,
        public int $height,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
