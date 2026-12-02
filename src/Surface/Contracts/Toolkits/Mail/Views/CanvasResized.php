<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

/**
 * A canvas's pixels changed: its size in pixels or its scale. ViewResized says its size in the toolkit's units changed;
 * a canvas that moves to a screen of another density keeps its size in units and gets only this.
 */
readonly class CanvasResized extends PrimitiveEventOccurred implements PrimitiveMail
{
    public function __construct(
        string $window,
        string $path,
        string $uuid,
        public readonly int $width,
        public readonly int $height,
        public readonly float $scale,
    ) {
        parent::__construct($window, $path, $uuid);
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return "canvas.resized.{$this->window}.{$this->path}";
    }
}
