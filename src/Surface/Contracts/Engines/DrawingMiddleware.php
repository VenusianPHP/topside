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

    /** @param Closure(FrameRequest): FrameResponse $next */
    public function handle(FrameRequest $request, Closure $next): FrameResponse;
}
