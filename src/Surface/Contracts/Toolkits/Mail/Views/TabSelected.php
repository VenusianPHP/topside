<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

final readonly class TabSelected implements PrimitiveMail
{
    /**
     * @param string|int|null $key the tab's, or null in a tab view made with titles
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public int $index,
        public string|int|null $key = null,
    ) {}

    public function window(): string { return $this->window; }
    public function path(): string { return $this->path; }
    public function uuid(): string { return $this->uuid; }
}
