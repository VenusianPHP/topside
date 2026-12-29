<?php

namespace Surface\Contracts\Pacing;

/**
 * One call from a frame source: now is a time to draw a frame.
 */
final readonly class FrameTick
{
    /**
     * @param int $number the tick's number, counted from 1 as the source was started
     * @param float $time when it came, in seconds on the source's clock
     * @param float $since the seconds since the tick before it, or since the source was started for the first
     * @param float|null $shown_at when a frame drawn now is expected to be shown, on the same clock, from a
     *                             source that knows; null from one that does not
     */
    public function __construct(
        public int $number,
        public float $time,
        public float $since,
        public ?float $shown_at = null,
    ) {}
}
