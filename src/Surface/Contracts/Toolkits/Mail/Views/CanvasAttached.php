<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A canvas attached its surface: the surface now has a geometry and a backing.
 */
final readonly class CanvasAttached implements PrimitiveMail
{
    /**
     * @param int $width in pixels
     * @param int $height in pixels
     * @param float $scale pixels per point
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public int $width,
        public int $height,
        public float $scale,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
