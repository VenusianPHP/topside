<?php

namespace Surface\Windowing;

use Closure;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\Contracts\IOPools\LoopResource;
use Voyager\IOPools\WorkerPools\Thread\ThreadSupport;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Voyager\Contracts\IOPools\Loop;

abstract class WindowingLibraryConnectionBridge implements WindowBridge
{
    /** @var array<string, NativeWindow> */
    protected array $windows = [];

    /** @var list<Closure> */
    protected array $afterCommitCallbacks = [];

    protected ?WindowingAPI $api = null;

    /**
     * Which libraries are online in this process, by bridge class.
     *
     * A library is started once for the whole process, so every bridge of one class answers from the same entry.
     *
     * @var array<class-string<self>, bool>
     */
    private static array $occupied = [];

    /**
     * The loop resource each library has in this process, by bridge class, with the descriptor it was made for.
     *
     * A library is driven by one loop at a time, so every bridge of one class hands out the same resource.
     *
     * @var array<class-string<self>, array{descriptor: int|null, resource: LoopResource}>
     */
    private static array $resources = [];

    public function __construct(
        protected FrameworkCore $app,
    ) {
        $this->wireAPILibrary();
    }

    abstract protected function wireAPILibrary(): void;

    abstract protected function factoryWindow(string $name): ?NativeWindow;

    /**
     * The library's own call that handles its waiting events, waiting up to $wait seconds for a first one.
     */
    abstract protected function commitLibrary(float $wait): void;

    /**
     * The library's calls, for the windows this bridge makes.
     */
    /**
     * The loop the application runs on, for a window that answers by promise.
     */
    public function loop(): Loop
    {
        return $this->app->make('event-loop');
    }

    public function api(): WindowingAPI
    {
        return $this->api;
    }

    /**
     * Whether this bridge's library is online in this process.
     */
    public function online(): bool
    {
        return $this->occupied();
    }

    /**
     * The library's one loop resource. Asking again with the same descriptor hands back the same resource,
     * so adding it to a loop twice adds nothing new; a different descriptor has the held one let go of its
     * watch and a new one made in its place.
     */
    public function factoryResource(?int $descriptor = null): LoopResource
    {
        $held = self::$resources[static::class] ?? null;

        if(is_null($held) || ($held['descriptor'] !== $descriptor))
        {
            $this->forgetResource();

            $held = self::$resources[static::class] = ['descriptor' => $descriptor, 'resource' => $this->makeResource($descriptor)];
        }

        return $held['resource'];
    }

    public function forgetResource(): void
    {
        $this->releaseSleeper();

        unset(self::$resources[static::class]);
    }

    /**
     * Makes the library's loop resource: a polled one, which suits any library. A bridge whose library can
     * end its own wait when the loop's descriptor turns readable overrides this to make a sleeper.
     */
    protected function makeResource(?int $descriptor): LoopResource
    {
        return new LibraryPoller($this);
    }

    public function afterCommit(Closure $callback): void
    {
        $this->afterCommitCallbacks[] = $callback;
    }

    /**
     * Removes a previously registered afterCommit callback.
     */
    public function forgetAfterCommit(Closure $callback): void
    {
        $this->afterCommitCallbacks = array_values(array_filter(
            $this->afterCommitCallbacks,
            static fn(Closure $registered): bool => $registered !== $callback,
        ));
    }

    public function commit(float $wait = 0.0): bool
    {
        $results = $this->occupied();

        if($results)
        {
            $this->commitLibrary(max(0.0, $wait));

            foreach($this->windows as $window)
            {
                if($window instanceof Window)
                {
                    $window->refresh();
                }
            }

            foreach(array_values($this->afterCommitCallbacks) as $callback)
            {
                $callback();
            }
        }

        return $results;
    }

    /**
     * The window of that name the bridge has made, and null when it has made none: unlike window(),
     * asking makes nothing.
     */
    public function opened(string $name): ?NativeWindow
    {
        return $this->windows[$name] ?? null;
    }

    public function window(string $name): ?NativeWindow
    {
        $results = null;

        if(!isset($this->windows[$name]))
        {
            $window = $this->factoryWindow($name);
            if($window)
            {
                $this->windows[$name] = $results = $window;
            }
        }
        else
        {
            $results = $this->windows[$name];
        }

        return $results;
    }

    /**
     * Closes every window this bridge made that is staged or open.
     */
    public function closeWindows(): void
    {
        foreach($this->windows as $window)
        {
            if($window->status() != ProvisioningStatus::UNPROVISIONED)
            {
                $window->close();
            }
        }
    }

    /**
     * Whether this bridge's library is online in this process.
     */
    protected function occupied(): bool
    {
        return self::$occupied[static::class] ?? false;
    }

    /**
     * Records whether this bridge's library is online in this process, and hands the answer back.
     */
    protected function occupy(bool $occupied): bool
    {
        return self::$occupied[static::class] = $occupied;
    }

    /**
     * The loop's descriptor, for a bridge whose library sleeps inside its own wait.
     *
     * @throws LoopResourceException when none was given
     */
    protected function requireDescriptor(?int $descriptor, string $library): int
    {
        if(is_null($descriptor))
        {
            throw LoopResourceException::descriptorRequired($library);
        }

        return $descriptor;
    }

    /**
     * The resource for a library that cannot watch a descriptor itself but has a call that ends its wait
     * from any thread: a sleeper woken by a second thread when the loop gives its descriptor and this PHP
     * can run one, otherwise the polled resource every library can have.
     *
     * @param Closure $wake the library's wake call; static and bound to nothing, since it runs on the second thread
     * @param array<int, int|float|string|bool|null> $arguments what $wake is called with
     */
    protected function threadWokenResource(?int $descriptor, string $library, Closure $wake, array $arguments = []): LoopResource
    {
        return !is_null($descriptor) && ThreadSupport::probe()->supported
            ? new ThreadWokenSleeper($this, $descriptor, $library, $wake, $arguments)
            : new LibraryPoller($this);
    }

    /**
     * Has the library's resource let go of its watch when it is a sleeper. A bridge calls it before its
     * library goes offline, for a watch that must not outlive the library; the resource is kept, and its
     * next sleep with the library online puts the watch back.
     */
    protected function releaseSleeper(): void
    {
        $resource = self::$resources[static::class]['resource'] ?? null;

        if($resource instanceof LibrarySleeper)
        {
            $resource->release();
        }
    }

    /**
     * Whether a window this bridge made is staged or open.
     */
    protected function windowsProvisioned(): bool
    {
        $results = false;

        foreach($this->windows as $window)
        {
            if($window->status() != ProvisioningStatus::UNPROVISIONED)
            {
                $results = true;
                break;
            }
        }

        return $results;
    }

    /**
     * Logs why the library, or a window of this bridge, refused what was asked of it.
     *
     * @param array<string, mixed> $context
     */
    public function logFailure(string $message, array $context = []): void
    {
        if($this->app->has('log'))
        {
            $this->app->make('log')->warning($message, $context);
        }
    }
}
