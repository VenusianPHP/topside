<?php

namespace Surface\Painting\Shading;

use WeakReference;
use Surface\Contracts\Drawing\Commands\GlyphRun;

/**
 * What a shader painter keeps for a run a text library set: a mask that library's painter made of it
 * for each way it is drawn. A run drawn again the same way is laid down from the same texture, and a
 * mask no frame drew is freed between frames. The run is held weakly, as the painter keeps this by
 * the run.
 */
final class GlyphMask
{
    /** @var WeakReference<GlyphRun> */
    private WeakReference $run;

    /**
     * The masks made of the run, by the transform, offset inside a pixel and size each was made for,
     * with the frame each was last drawn in.
     *
     * @var array<string, array{texture: mixed, width: int, height: int, frame: int}>
     */
    public array $made = [];

    public function __construct(GlyphRun $run)
    {
        $this->run = WeakReference::create($run);
    }

    public function run(): ?GlyphRun
    {
        return $this->run->get();
    }
}
