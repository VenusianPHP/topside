<?php

namespace Surface\Contracts\Engines;

use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;

interface Engine
{
    public function supports(Capability $capability): bool;

    /** @return list<class-string> The forms a frame of this engine can be given in, most wanted first. */
    public function gives(): array;

    /** @return list<class-string> The forms of a place this engine can draw onto; empty when it draws only into its own. */
    public function takes(): array;

    /** @return list<FormatSpec> The formats of lent pixel memory this engine draws into, most wanted first; empty when it draws into none. */
    public function draws(): array;

    /** @return list<FormatSpec> The formats a frame of its own comes in, on a surface that lends nothing, most wanted first; empty when it gives no pixel memory. */
    public function makes(): array;

    /**
     * A frame on $surface. The engine draws straight into the first thing the surface lends that it takes; on a
     * surface that lends nothing, into a place of its own at the surface's size. The frame is the caller's to keep.
     *
     * @throws EngineException When the surface lends something and none of it is in a form this engine takes.
     */
    public function frame(DrawingSurface $surface): Frame;

    /** Draws the request's lists into its frame, in their order. */
    public function execute(FrameRequest $request): FrameResponse;
}
