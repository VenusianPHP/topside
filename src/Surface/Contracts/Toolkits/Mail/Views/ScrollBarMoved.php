<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A person moved a scroll bar: they dragged its thumb or clicked in its track.
 */
final readonly class ScrollBarMoved implements PrimitiveMail
{
    /**
     * @param float $value where the bar stands now, from 0 to its maximum
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public float $value,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
