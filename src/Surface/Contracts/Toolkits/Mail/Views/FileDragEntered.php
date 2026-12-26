<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A drag that carries files from another application came over a primitive that accepts them.
 */
final readonly class FileDragEntered implements PrimitiveMail
{
    /**
     * @param float $x in points from the primitive's left edge
     * @param float $y in points from the primitive's upper edge
     * @param int|null $count how many files and folders it carries; null when the library says only as they are dropped
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public float $x,
        public float $y,
        public ?int $count,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
