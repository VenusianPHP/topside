<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * Files and folders from another application were dropped on a primitive that accepts them. The drag has
 * ended with it: nothing says that it left.
 */
final readonly class FilesDropped implements PrimitiveMail
{
    /**
     * @param string $path the primitive's
     * @param list<string> $paths where each file and folder is, in the order the system gave them
     * @param float $x in points from the primitive's left edge
     * @param float $y in points from the primitive's upper edge
     */
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public array $paths,
        public float $x,
        public float $y,
    ) {}

    public function window(): string { return $this->window; }

    public function path(): string { return $this->path; }

    public function uuid(): string { return $this->uuid; }
}
