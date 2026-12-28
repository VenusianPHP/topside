<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Closure;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\WindowPlace;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;

class FakeHybridWindow implements MixedFunctionWindow
{
    /** @var list<Closure> */
    private array $beforeClose = [];

    /** @var list<Closure> */
    private array $closeRequested = [];

    /** @var list<Closure> */
    private array $focusChanged = [];

    /** @var list<Closure> */
    private array $resized = [];

    /** @var list<Closure> */
    private array $moved = [];

    private ?WindowPlace $place = null;

    private ProvisioningStatus $status = ProvisioningStatus::HYBRID;

    private object $native;

    private string $title = '';

    private bool $focused = false;

    public function __construct(
        private readonly string $name,
        private readonly WindowBridge $bridge,
    ) {
        $this->native = (object) ['window' => $name];
    }

    public function name(): string { return $this->name; }

    public function bridge(): WindowBridge { return $this->bridge; }

    public function toolkit(): string { return 'test'; }

    public function nativeWindow(): mixed { return $this->status === ProvisioningStatus::HYBRID ? $this->native : null; }

    public function status(): ProvisioningStatus { return $this->status; }

    public function open(WindowOptions $options = new WindowOptions()): bool { return true; }

    public function stage(WindowOptions $options = new WindowOptions()): static { return $this; }

    public function queueSurface(DrawingSurface $surface): static { return $this; }

    public function unqueueSurface(): static { return $this; }

    public function drawingSurface(): ?DrawingSurface { return null; }

    /** An open window hosts no surface, so it shows none. */
    public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool { return false; }

    public function logFailure(string $message, array $context = []): void {}

    public function beforeClose(Closure $callback): void { $this->beforeClose[] = $callback; }

    public function title(): string { return $this->title; }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function focused(): bool { return $this->focused; }

    public function onCloseRequested(Closure $callback): void { $this->closeRequested[] = $callback; }

    public function onFocusChanged(Closure $callback): void { $this->focusChanged[] = $callback; }

    public function onResized(Closure $callback): void { $this->resized[] = $callback; }
    public function place(): ?WindowPlace { return $this->place; }
    public function onMoved(Closure $callback): void { $this->moved[] = $callback; }

    public function simulateMove(int $x, int $y): void
    {
        $this->place = new WindowPlace($x, $y);
        foreach ($this->moved as $cb) {
            $cb($this->place);
        }
    }

    public function simulateFocus(bool $focused): void
    {
        $this->focused = $focused;
        foreach (array_values($this->focusChanged) as $cb) {
            $cb($focused);
        }
    }

    public function simulateResize(int $width, int $height): void
    {
        foreach (array_values($this->resized) as $cb) {
            $cb($width, $height);
        }
    }

    public function simulateCloseRequest(): void
    {
        if ($this->closeRequested === []) {
            $this->close();

            return;
        }
        foreach (array_values($this->closeRequested) as $cb) {
            $cb();
        }
    }

    public function close(): static
    {
        $callbacks = $this->beforeClose;
        $this->beforeClose = [];
        foreach ($callbacks as $callback) {
            $callback();
        }
        $this->status = ProvisioningStatus::UNPROVISIONED;

        return $this;
    }
}
