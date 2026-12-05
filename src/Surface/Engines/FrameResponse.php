<?php

namespace Surface\Engines;

use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\EngineCapability;
use Surface\Contracts\Engines\FrameOutcome;

/** What a pipeline answers: the frame, whether it is shown, what changed in it and what was left out. */
readonly class FrameResponse
{
    /**
     * @param list<array{int, int, int, int}> $changed x, y, width, height in pixels; the whole frame on a first draw.
     * @param list<EngineCapability> $missed What the lists used and the driver lacks.
     */
    public function __construct(
        public Frame $frame,
        public FrameOutcome $outcome,
        public array $changed,
        public array $missed,
    ) {}

    /** A copy with another frame. */
    public function withFrame(Frame $frame): static
    {
        return new static($frame, $this->outcome, $this->changed, $this->missed);
    }

    /**
     * A copy with $rects changed as well.
     *
     * @param list<array{int, int, int, int}> $rects
     */
    public function withChanged(array $rects): static
    {
        return new static($this->frame, $this->outcome, [...$this->changed, ...$rects], $this->missed);
    }
}
