<?php

namespace Surface\Contracts\Engines;

use Closure;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;

/**
 * What runs before and after a frame is drawn. What it does before it calls $next happens before the drawing; what it
 * does after happens after.
 */
interface DrawingMiddleware
{
    public function stage(): MiddlewareStage;

    /** @return list<class-string> The forms of a frame it can work on. */
    public function takes(): array;

    /** @return list<class-string> The forms it may hand back; empty when it never replaces the frame. */
    public function gives(): array;

    /** Whether it writes into a frame it is handed. False for one that only reads it, adds lists, or answers with a frame of its own. */
    public function writes(): bool;

    /**
     * Whether it answers with a frame of its own that it keeps from one draw to the next, and brings up to date.
     * One that answers true writes the rects it is handed only into the frame it answered with on its last pass for
     * that source frame. Any other frame of its own it brings up to date whole.
     */
    public function keeps(): bool;

    /** @param Closure(FrameRequest): FrameResponse $next */
    public function handle(FrameRequest $request, Closure $next): FrameResponse;
}
