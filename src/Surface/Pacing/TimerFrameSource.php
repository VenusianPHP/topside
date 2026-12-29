<?php

namespace Surface\Pacing;

use Closure;
use Surface\Contracts\Pacing\FrameTick;
use Surface\Contracts\Pacing\FrameSource;

/**
 * A frame source that needs no library: it asks for one deadline at a time, each set from the due
 * time of the tick before, so its ticks keep their own beat and are not held to another timer's grid.
 * A tick that comes late is delivered once, with the interval it really had, and the beats that were
 * missed are not replayed.
 *
 * It is given how to ask for a deadline and how to read the time, so it holds no loop and no clock of
 * its own.
 */
final class TimerFrameSource implements FrameSource
{
    private ?Closure $each = null;

    private ?float $limit = null;

    /** Counts the starts, so a deadline asked for before a stop or a new start delivers nothing. */
    private int $run = 0;

    private int $number = 0;

    /** When the next tick is due. */
    private float $due = 0.0;

    /** When the last tick was delivered, or when the source was started. */
    private float $last = 0.0;

    /**
     * @param float $rate ticks a second
     * @param Closure(float, Closure(): void): mixed $at asks for a call after that many seconds
     * @param Closure(): float $now the time, in seconds
     */
    public function __construct(
        private readonly float $rate,
        private readonly Closure $at,
        private readonly Closure $now,
    ) {}

    public function start(Closure $each): void
    {
        $this->each = $each;
        $this->run++;
        $this->number = 0;
        $this->last = ($this->now)();
        $this->due = $this->last + $this->interval();
        $this->wait($this->run);
    }

    public function stop(): void
    {
        $this->each = null;
        $this->run++;
    }

    public function rate(): float
    {
        return $this->rate;
    }

    public function limit(?float $frames_a_second): void
    {
        $this->limit = (!is_null($frames_a_second) && ($frames_a_second > 0.0)) ? $frames_a_second : null;
    }

    private function interval(): float
    {
        return 1.0 / $this->rate;
    }

    private function wait(int $run): void
    {
        ($this->at)(max(0.0, $this->due - ($this->now)()), fn () => $this->fire($run));
    }

    private function fire(int $run): void
    {
        $each = $this->each;

        if (($run !== $this->run) || is_null($each)) {
            return;
        }

        $now = ($this->now)();
        // The next beat is the one after this tick's own, unless that has gone by too: then nothing is made up.
        $next = $this->due + $this->interval();
        $this->due = ($next > $now) ? $next : $now + $this->interval();
        $this->wait($run);

        // Under a limit, a tick that follows the last delivered one too closely is dropped. Half a
        // beat of leeway keeps a tick that is due exactly on the limit.
        if (!is_null($this->limit) && (($now - $this->last) < ((1.0 / $this->limit) - ($this->interval() / 2.0)))) {
            return;
        }

        $since = $now - $this->last;
        $this->last = $now;
        $each(new FrameTick(++$this->number, $now, $since));
    }
}
