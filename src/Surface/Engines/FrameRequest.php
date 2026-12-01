<?php

namespace Surface\Engines;

use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\EngineException;

/** What a pipeline is asked to draw: the draw lists and the frame they are drawn into. */
readonly class FrameRequest
{
    /**
     * @param list<DrawList> $lists Drawn in order, the first under the rest.
     * @param list<class-string> $accepts The forms the frame is wanted in, most wanted first; empty when any will do.
     * @param list<FormatSpec> $formats The formats pixel memory is wanted in, most wanted first; empty when any will do.
     * @param FrameHolds $holds What the frame holds when the lists are drawn into it.
     *
     * @throws EngineException When it names formats and does not accept pixel memory.
     */
    public function __construct(
        public Frame $frame,
        public array $lists,
        public array $accepts = [],
        public array $formats = [],
        public FrameHolds $holds = FrameHolds::NOTHING,
    ) {
        if ($formats !== [] && ! in_array(PixelMemory::class, $accepts, true)) {
            throw EngineException::formatsWithoutMemory($accepts);
        }
    }

    /** A copy with $list drawn under the rest. */
    public function withListUnder(DrawList $list): static
    {
        return new static($this->frame, [$list, ...$this->lists], $this->accepts, $this->formats, $this->holds);
    }

    /** A copy with $list drawn over the rest. */
    public function withListOver(DrawList $list): static
    {
        return new static($this->frame, [...$this->lists, $list], $this->accepts, $this->formats, $this->holds);
    }

    /** A copy that says the frame holds nothing to keep. */
    public function withNothing(): static
    {
        return new static($this->frame, $this->lists, $this->accepts, $this->formats, FrameHolds::NOTHING);
    }

    /** A copy that draws over what the frame already holds. */
    public function withBackdrop(): static
    {
        return new static($this->frame, $this->lists, $this->accepts, $this->formats, FrameHolds::BACKDROP);
    }
}
