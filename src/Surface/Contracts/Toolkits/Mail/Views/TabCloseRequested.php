<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A tab's close control was pressed. Nothing has been removed: the view removes the tab, or leaves it.
 */
final readonly class TabCloseRequested implements PrimitiveMail
{
    /**
     * @param string $path the tab view's
     * @param string|int $key the tab's
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public string|int $key,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
