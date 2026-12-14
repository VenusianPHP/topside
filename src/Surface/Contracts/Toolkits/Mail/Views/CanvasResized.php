<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * An attached canvas changed size or scale, and its surface was reshaped to match.
 */
final readonly class CanvasResized implements PrimitiveMail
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
