<?php

namespace Surface\Windowing;

use Closure;
use parallel\Future;
use parallel\Runtime;

/**
 * A second thread that waits on a descriptor for a windowing library that has no call to watch one
 * itself, but does have a call that ends its wait from any thread. When the descriptor turns readable
 * the thread makes that call, and the library's wait on the first thread ends.
 *
 * The two threads talk over a socket pair: the first sends "a" to arm one report and "q" to end the
 * thread, and the thread sends "f" as it reports. Waiting on the pair as well as the descriptor is what
 * lets the thread be ended while it is blocked.
 */
class WakeThread
{
    protected ?Runtime $runtime = null;

    protected ?Future $task = null;

    /** @var resource|null this thread's end of the pair */
    protected mixed $control = null;

    /** @var resource|null the watcher's end, kept open here for as long as the watcher runs */
    protected mixed $handed = null;

    protected bool $armed = false;

    /**
     * @param Closure $wake the library's call that ends its wait; static and bound to nothing, since it runs on the watcher
     * @param array<int, int|float|string|bool|null> $arguments what $wake is called with
     */
    public function __construct(
        protected int $descriptor,
        protected Closure $wake,
        protected array $arguments = [],
    ) {}

    public function __destruct()
    {
        $this->stop();
    }

    public function running(): bool
    {
        return !is_null($this->task) && !$this->task->done();
    }

    /**
     * Starts the watcher, when it is not running already.
     *
     * @return bool whether it is running
     */
    public function start(): bool
    {
        if(is_null($this->runtime))
        {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

            if($pair)
            {
                [$this->control, $this->handed] = $pair;
                stream_set_blocking($this->control, false);

                $this->armed = false;
                $this->runtime = new Runtime();
                $this->task = $this->runtime->run(static function(int $descriptor, int $control, Closure $wake, array $arguments): void {
                    $watched = fopen("php://fd/{$descriptor}", 'r');
                    $commands = fopen("php://fd/{$control}", 'r+');

                    while($watched && $commands && fread($commands, 1) === 'a')
                    {
                        $read = [$watched, $commands];
                        $write = $except = null;

                        if(stream_select($read, $write, $except, null) && !in_array($commands, $read, true))
                        {
                            fwrite($commands, 'f');
                            $wake(...$arguments);
                        }
                    }
                }, [$this->descriptor, $this->handed, $this->wake, $this->arguments]);
            }
        }

        return $this->running();
    }

    /**
     * Has the watcher report the next time the descriptor turns readable. It reports once each time it is
     * armed, so a descriptor that stays readable wakes the library once, not without end.
     *
     * @return bool false when the watcher is not running
     */
    public function arm(): bool
    {
        $results = $this->running();

        if($results)
        {
            if(fread($this->control, 64))
            {
                $this->armed = false;
            }

            if(!$this->armed)
            {
                fwrite($this->control, 'a');
                $this->armed = true;
            }
        }

        return $results;
    }

    /**
     * Ends the watcher and waits for its thread to be gone.
     */
    public function stop(): void
    {
        if($this->runtime)
        {
            fwrite($this->control, 'q');
            $this->runtime->close();

            fclose($this->control);
            fclose($this->handed);

            $this->runtime = $this->task = $this->control = $this->handed = null;
            $this->armed = false;
        }
    }
}
