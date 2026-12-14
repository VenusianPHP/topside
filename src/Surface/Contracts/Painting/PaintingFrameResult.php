<?php

namespace Surface\Contracts\Painting;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;

/**
 * The answer to a frame sent down any painting route.
 */
final readonly class PaintingFrameResult
{
    /**
     * @param bool $ok whether the frame was painted
     * @param list<Rect> $repainted the rectangles, in pixels, the frame changed
     * @param PixelMemory|null $memory the painter's memory the frame was painted into
     * @param bool $dropped true when a newer frame replaced this one before it was sent, so nothing was painted
     * @param string|null $error why the frame was not painted, when the route knows
     */
    public function __construct(
        public bool $ok,
        public array $repainted = [],
        public ?PixelMemory $memory = null,
        public bool $dropped = false,
        public ?string $error = null,
    ) {}

    public static function failed(string $error): self
    {
        return new self(false, error: $error);
    }

    public static function droppedFrame(): self
    {
        return new self(false, dropped: true);
    }
}
