<?php

namespace Surface\Contracts\Pacing;

use Closure;

/**
 * Says when to draw a frame. It does not look at who draws: an application still owed a frame reads
 * its painter and decides whether to draw this tick.
 */
interface FrameSource
{
    /**
     * Starts calling $each with a FrameTick, on the application's loop. Started again, the new closure
     * takes the old one's place and the ticks are counted from 1.
     *
     * @param Closure(FrameTick): mixed $each
     */
    public function start(Closure $each): void;

    public function stop(): void;

    /**
     * The ticks a second it gives with no limit set.
     */
    public function rate(): float;

    /**
     * No two ticks are delivered closer together than this many frames a second allows; null for no
     * limit.
     */
    public function limit(?float $frames_a_second): void;
}
