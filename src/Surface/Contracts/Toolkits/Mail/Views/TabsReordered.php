<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A tab was dragged along its bar and let go at another place.
 */
final readonly class TabsReordered implements PrimitiveMail
{
    /**
     * @param string $path the tab view's
     * @param list<string|int> $keys every tab's, in the order they are in now
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public array $keys,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
