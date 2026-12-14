<?php

namespace Surface\Windowing;

use Voyager\IOPools\Resources\Sleeper;

/**
 * A loop resource for a windowing library that sleeps inside its own wait. The loop's wait happens in
 * the library, for no longer than the loop allows, and ends early when the loop's descriptor turns readable.
 */
abstract class LibrarySleeper extends Sleeper
{
    /**
     * The loop's descriptor as a stream, opened the first time the library is offline at a sleep.
     *
     * @var resource|null
     */
    private mixed $idle = null;

    public function __construct(
        protected WindowingLibraryConnectionBridge $bridge,
        protected int $descriptor,
    ) {}

    public function sleep(int $budget_ns): void
    {
        if($this->bridge->online())
        {
            $this->watch();
            $this->bridge->commit($budget_ns / 1_000_000_000);
        }
        else
        {
            $this->unwatch();
            $this->idle($budget_ns);
        }
    }

    public function tick(): void
    {
        $this->bridge->commit();
    }

    /**
     * Lets go of the watch now. The bridge calls it before its library goes offline, for a watch that
     * must not outlive the library; the next sleep with the library online puts it back.
     */
    public function release(): void
    {
        $this->unwatch();
    }

    /**
     * Has the library end its wait when the loop's descriptor turns readable. Called before every sleep
     * while the library is online, so it only has to make sure the watch is in place and armed.
     */
    abstract protected function watch(): void;

    /**
     * Lets go of the watch. Called before every sleep while the library is offline.
     */
    abstract protected function unwatch(): void;

    /**
     * Waits on the loop's descriptor alone, for the turns where the library is offline and cannot wait.
     */
    private function idle(int $budget_ns): void
    {
        $this->idle ??= fopen("php://fd/{$this->descriptor}", 'r');

        $read = [$this->idle];
        $write = $except = null;

        stream_select($read, $write, $except, intdiv($budget_ns, 1_000_000_000), intdiv($budget_ns % 1_000_000_000, 1000));
    }
}
