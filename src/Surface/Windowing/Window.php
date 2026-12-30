<?php

namespace Surface\Windowing;

use Closure;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\WindowPlace;
use Surface\Contracts\Windowing\StateMachines\WindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\WindowUnprovisioned;
use Surface\Contracts\Windowing\WindowMode;
use Throwable;
use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\AnnouncesLeaving;

/**
 * A library's window, and the host of the drawing surface it stages. This class keeps the books: the
 * surface queued and attached with the window's state, and its geometry and backing kept current. A
 * library's window makes the native window, and answers measure() and back() from its library.
 */
abstract class Window implements NativeWindow
{
    protected WindowState $state;

    /** @var list<Closure> */
    protected array $beforeCloseCallbacks = [];

    /** @var list<Closure(): void> called once the window that waits for its painters has closed */
    private array $afterLeft = [];

    /** Whether the window is waiting for the painters on its surface before it closes. */
    private bool $leaving = false;

    /** The promise closing() answered while the window waits. */
    private ?Promise $closing = null;

    protected string $title = '';

    protected bool $lastFocused = false;

    /** @var array{0: int, 1: int}|null */
    protected ?array $lastPointSize = null;

    /** @var list<Closure> */
    protected array $closeRequestedCallbacks = [];

    /** @var list<Closure> */
    protected array $focusChangedCallbacks = [];

    /** @var list<Closure> */
    protected array $resizedCallbacks = [];

    protected ?WindowPlace $lastPlace = null;

    /** The mode the window was last seen in. A window opens windowed. */
    protected WindowMode $lastMode = WindowMode::WINDOWED;

    /** @var list<Closure(WindowMode): void> */
    protected array $modeChangedCallbacks = [];

    /** @var list<Closure> */
    protected array $movedCallbacks = [];

    public function __construct(
        public readonly string $name,
        protected WindowingLibraryConnectionBridge $bridge,
    ) {
        $this->state = new WindowUnprovisioned();
    }

    public function name(): string
    {
        return $this->name;
    }

    public function bridge(): WindowBridge
    {
        return $this->bridge;
    }

    public function beforeClose(Closure $callback): void
    {
        $this->beforeCloseCallbacks[] = $callback;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        if ($this->status() != ProvisioningStatus::UNPROVISIONED) {
            $this->applyTitle($title);
        }

        return $this;
    }

    public function focused(): bool
    {
        return $this->status() != ProvisioningStatus::UNPROVISIONED && $this->readFocused();
    }

    public function onCloseRequested(Closure $callback): void
    {
        $this->closeRequestedCallbacks[] = $callback;
    }

    public function onFocusChanged(Closure $callback): void
    {
        $this->focusChangedCallbacks[] = $callback;
    }

    public function onResized(Closure $callback): void
    {
        $this->resizedCallbacks[] = $callback;
    }

    public function place(): ?WindowPlace
    {
        return $this->status() == ProvisioningStatus::UNPROVISIONED ? null : $this->readPlace();
    }

    public function onMoved(Closure $callback): void
    {
        $this->movedCallbacks[] = $callback;
    }

    /**
     * The mode the window is in, as its library last reported it. A window whose library does not say
     * is windowed.
     */
    public function mode(): WindowMode
    {
        return $this->lastMode;
    }

    /**
     * @param Closure(WindowMode): void $changed called with the new mode once the library reports it
     */
    public function onModeChanged(Closure $changed): void
    {
        $this->modeChangedCallbacks[] = $changed;
    }

    public function closeRequested(): void
    {
        if ($this->status() == ProvisioningStatus::UNPROVISIONED) {
            return;
        }

        if ($this->closeRequestedCallbacks === []) {
            $this->close();

            return;
        }

        foreach (array_values($this->closeRequestedCallbacks) as $callback) {
            $callback();
        }
    }

    protected function applyTitle(string $title): void {}

    /**
     * Where the open window is, read from the library. A library that does not say leaves this as it is.
     */
    protected function readPlace(): ?WindowPlace
    {
        return null;
    }

    protected function readFocused(): bool
    {
        return false;
    }

    /**
     * The mode the open window is in, read from the library; null from a library that does not say,
     * whose windows stay windowed.
     */
    protected function readMode(): ?WindowMode
    {
        return null;
    }

    /**
     * Closes the window once every painter prepared on its surface has let the surface go, and then
     * calls $closed. Nothing waits here: a painter on a painting thread finishes the frame it is on
     * and answers, and the window is closed the turn it has. With no painter on the surface the
     * window is closed, and $closed called, in this call. Asked again while it waits, it closes once
     * and calls each $closed.
     *
     * @param (Closure(): void)|null $closed
     */
    public function closeWhenLeft(?Closure $closed = null): void
    {
        if (!is_null($closed)) {
            $this->afterLeft[] = $closed;
        }

        if ($this->leaving) {
            return;
        }

        $pending = $this->paintersLeaving();

        if ($pending === []) {
            $this->closeLeft();

            return;
        }

        $this->leaving = true;
        $left = count($pending);

        foreach ($pending as $promise) {
            // However a painter answers, and when its painting side was lost, it holds the window no longer.
            $promise->finally(function () use (&$left): void {
                if (--$left === 0) {
                    $this->closeLeft();
                }
            });
        }
    }

    /**
     * As closeWhenLeft(), answered by promise. A second call while the first waits answers the same
     * promise.
     *
     * @return Promise<bool> true when the window closed
     */
    public function closing(): Promise
    {
        if (is_null($this->closing)) {
            $promise = $this->closing = $this->bridge->loop()->promise();
            $this->closeWhenLeft(function () use ($promise): void {
                $promise->resolve($this->status() === ProvisioningStatus::UNPROVISIONED);
            });
        }

        return $this->closing;
    }

    /**
     * For a package's close(), before it closes the native window: has every painter prepared on the
     * window's surface let the surface go, and waits for each, as releasing a painter waits. A
     * package that does not call this closes under its painters, as every package did before.
     */
    protected function waitForPainters(): void
    {
        foreach ($this->paintersLeaving() as $promise) {
            try {
                $promise->wait();
            } catch (Throwable $thrown) {
                $this->logFailure("A painter on window [{$this->name}] failed as it let the surface go: ".$thrown::class.': '.$thrown->getMessage());
            }
        }
    }

    /**
     * Tells the painters on the window's surface that it is going.
     *
     * @return list<Promise> the promises of those that have not let it go yet
     */
    private function paintersLeaving(): array
    {
        $surface = $this->drawingSurface();

        return ($surface instanceof AnnouncesLeaving) ? $surface->leaving() : [];
    }

    private function closeLeft(): void
    {
        $this->leaving = false;
        $this->closing = null;
        $closed = $this->afterLeft;
        $this->afterLeft = [];
        $this->close();

        foreach ($closed as $callback) {
            $callback();
        }
    }

    /**
     * Runs registered beforeClose callbacks while the native window is still alive.
     */
    protected function runBeforeClose(): void
    {
        $callbacks = $this->beforeCloseCallbacks;
        $this->beforeCloseCallbacks = [];

        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    public function status(): ProvisioningStatus
    {
        return $this->state->status;
    }

    public function queueSurface(DrawingSurface $surface): static
    {
        $queued = $this->drawingSurface();

        if($this->status() != ProvisioningStatus::UNPROVISIONED)
        {
            $this->bridge->logFailure("Window [{$this->name}] did not queue a surface: it is ".strtolower($this->status()->name).'.');
        }
        elseif($queued !== $surface)
        {
            if($surface->claim($this))
            {
                $queued?->release($this);
                $this->state = new WindowUnprovisioned($surface);
            }
            else
            {
                $this->bridge->logFailure("Window [{$this->name}] did not queue a surface: another host has it.");
            }
        }

        return $this;
    }

    public function unqueueSurface(): static
    {
        $queued = $this->drawingSurface();

        if($this->status() != ProvisioningStatus::UNPROVISIONED)
        {
            $this->bridge->logFailure("Window [{$this->name}] did not unqueue its surface: it is ".strtolower($this->status()->name).'.');
        }
        elseif($queued)
        {
            $queued->release($this);
            $this->state = new WindowUnprovisioned();
        }

        return $this;
    }

    public function drawingSurface(): ?DrawingSurface
    {
        return $this->state->surface;
    }

    /**
     * Whether the window is staged and its surface can be drawn on.
     */
    public function drawable(): bool
    {
        return ($this->status() == ProvisioningStatus::STAGED) && ($this->drawingSurface()?->drawable() ?? false);
    }

    public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool
    {
        $refusal = match(true) {
            $surface !== $this->drawingSurface() => 'the surface is not the one it hosts',
            $this->status() != ProvisioningStatus::STAGED => 'it is '.strtolower($this->status()->name),
            !($this instanceof OutputsPixels) => 'its library shows no pixel memory',
            !$this->output($pixels, ...$changed) => 'its library showed nothing',
            default => null,
        };

        if($refusal)
        {
            $this->logFailure("Window [{$this->name}] did not show its surface's pixels: {$refusal}.");
        }

        return is_null($refusal);
    }

    public function logFailure(string $message, array $context = []): void
    {
        $this->bridge->logFailure($message, $context);
    }

    /**
     * Brings the surface's geometry and backing in line with the window's. The bridge calls it for each
     * of its windows after the library has handled its events, so a resize, a size that stops being 0
     * and a move to a display with another scale are all picked up the turn they happen.
     */
    public function refresh(): void
    {
        if ($this->status() == ProvisioningStatus::UNPROVISIONED) {
            return;
        }

        $geometry = $this->measure();
        $surface = $this->drawingSurface();

        if (($this->status() == ProvisioningStatus::STAGED) && $surface) {
            if ($geometry != $surface->geometry()) {
                $backing = $this->back($surface);

                if (is_null($backing)) {
                    $this->bridge->logFailure("Window [{$this->name}] lost its surface's backing on a resize: the surface keeps its geometry and has nothing to draw through.");
                }

                $surface->reshape($this, $geometry, $backing ?? new SurfaceBacking());
            }
        }

        $scale = $geometry->scale > 0.0 ? $geometry->scale : 1.0;
        $pointSize = [(int) round($geometry->width / $scale), (int) round($geometry->height / $scale)];

        if ($pointSize[0] > 0 && $pointSize[1] > 0 && is_null($this->lastPointSize)) {
            // The size the window opened at is where it starts, not a change of size.
            $this->lastPointSize = $pointSize;
        } elseif ($pointSize[0] > 0 && $pointSize[1] > 0 && $pointSize !== $this->lastPointSize) {
            $this->lastPointSize = $pointSize;
            foreach (array_values($this->resizedCallbacks) as $callback) {
                $callback($pointSize[0], $pointSize[1]);
            }
        }

        // Where the window opened is where it starts, not a move.
        $place = $this->place();
        $moved = !is_null($place) && !is_null($this->lastPlace) && $place != $this->lastPlace;
        $this->lastPlace = $place ?? $this->lastPlace;

        if ($moved) {
            foreach (array_values($this->movedCallbacks) as $callback) {
                $callback($place);
            }
        }

        // A change of mode is reported once it has happened, whoever asked: a call, or a person at the window.
        $mode = $this->readMode();

        if (!is_null($mode) && ($mode !== $this->lastMode)) {
            $this->lastMode = $mode;

            foreach (array_values($this->modeChangedCallbacks) as $callback) {
                $callback($mode);
            }
        }

        $focused = $this->focused();
        if ($focused !== $this->lastFocused) {
            $this->lastFocused = $focused;
            foreach (array_values($this->focusChangedCallbacks) as $callback) {
                $callback($focused);
            }
        }
    }

    /**
     * The window's size in pixels and its scale, read from the library.
     */
    abstract protected function measure(): SurfaceGeometry;

    /**
     * What the library gives the surface to draw through: the window's native handle and any pixel
     * memory it lends.
     *
     * @return SurfaceBacking|null null when the library cannot give the surface what it asks for
     */
    abstract protected function back(DrawingSurface $surface): ?SurfaceBacking;

    /**
     * Takes the state a stage or an open becomes, once the native window is made. A stage with a surface
     * attaches it first; when the library cannot back it, the state is left as it was and the window's
     * stage() closes the native window it made.
     *
     * @return bool whether the window took the state
     */
    protected function provisioned(WindowState $becomes): bool
    {
        $results = true;
        $surface = $becomes->surface;

        if($surface)
        {
            $backing = $this->back($surface);

            if(is_null($backing))
            {
                $this->bridge->logFailure("Window [{$this->name}] did not stage: its library cannot give the surface what it asks for.", ['surface' => $surface::class]);
            }

            $results = !is_null($backing) && $surface->attach($this, $this->measure(), $backing);
        }

        if($results)
        {
            $this->state = $becomes;
        }

        return $results;
    }

    /**
     * Takes the unprovisioned state once the native window is closed. An attached surface is detached
     * and stays queued for the next stage.
     */
    protected function unprovisioned(): void
    {
        $surface = $this->drawingSurface();

        $surface?->detach($this);

        $this->lastFocused = false;
        $this->lastPointSize = null;
        $this->lastPlace = null;
        $this->lastMode = WindowMode::WINDOWED;
        $this->state = new WindowUnprovisioned($surface);
    }

    /**
     * Why this window may not be staged or opened with these options, or null when it may.
     *
     * @param bool $opening true for open(), which a queued surface refuses
     */
    protected function refusal(WindowOptions $options, bool $opening = false): ?string
    {
        $results = null;

        if(!$this->bridge->online())
        {
            $results = 'its library is not online';
        }
        elseif($this->status() != ProvisioningStatus::UNPROVISIONED)
        {
            $results = 'it is already '.strtolower($this->status()->name);
        }
        elseif($options->width < 1 || $options->height < 1)
        {
            $results = "its size of {$options->width} x {$options->height} is not positive";
        }
        elseif($opening && $this->drawingSurface())
        {
            $results = 'a surface is queued for a stage';
        }

        return $results;
    }
}
