<?php

namespace Surface\Windowing;

use Closure;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;

/**
 * A sleeper for a library that cannot watch a descriptor itself but can be woken from any thread. A
 * second thread watches the loop's descriptor and makes the library's wake call.
 */
class ThreadWokenSleeper extends LibrarySleeper
{
    protected WakeThread $thread;

    /**
     * @param string $library the library's name, for the message when the thread cannot be started
     * @param Closure $wake the library's call that ends its wait; static and bound to nothing
     * @param array<int, int|float|string|bool|null> $arguments what $wake is called with
     */
    public function __construct(
        WindowingLibraryConnectionBridge $bridge,
        int $descriptor,
        protected string $library,
        Closure $wake,
        array $arguments = [],
    ) {
        parent::__construct($bridge, $descriptor);

        $this->thread = new WakeThread($descriptor, $wake, $arguments);
    }

    /**
     * Whether the thread that wakes the library for the loop is running.
     */
    public function watching(): bool
    {
        return $this->thread->running();
    }

    protected function watch(): void
    {
        if(!($this->thread->start() && $this->thread->arm()))
        {
            throw LoopResourceException::descriptorUnwatchable($this->library, $this->descriptor);
        }
    }

    protected function unwatch(): void
    {
        $this->thread->stop();
    }
}
