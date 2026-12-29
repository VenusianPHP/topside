<?php

namespace Surface\Pacing;

use Closure;
use Surface\Contracts\Pacing\FrameSource;
use Surface\Contracts\Pacing\FrameSourceDriver;

/**
 * The timer driver, which ships with Topside. A source ticks at the refresh rate of the display its
 * window is on, where the windowing library reports one, and sixty times a second where it does not.
 */
final class TimerFrameSourceDriver implements FrameSourceDriver
{
    /**
     * @param Closure(float, Closure(): void): mixed $at asks the loop for a call after that many seconds
     * @param Closure(): float $now the time, in seconds
     * @param Closure(?string): float $refresh the refresh rate of a window's display, 0 when it is not known
     */
    public function __construct(
        private readonly Closure $at,
        private readonly Closure $now,
        private readonly Closure $refresh,
    ) {}

    public function source(?string $window = null): FrameSource
    {
        $refresh = ($this->refresh)($window);

        return new TimerFrameSource(($refresh > 0.0) ? $refresh : 60.0, $this->at, $this->now);
    }
}
