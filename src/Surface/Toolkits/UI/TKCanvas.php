<?php

namespace Surface\Toolkits\UI;

use Closure;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Toolkits\UI\TKCanvas as CanvasContract;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;

/**
 * A widget that hosts a drawing surface. This class keeps the books, as Surface\Windowing\Window does
 * for a stage: the surface claimed when the canvas is built, attached once the widget is in a window,
 * kept in line with the widget every turn, and let go when the canvas is removed. A toolkit's canvas
 * makes the widget to suit the surface, and answers unsuited(), realized(), measure() and back() from
 * its library.
 */
abstract class TKCanvas extends TKPrimitive implements CanvasContract
{
    /**
     * The surface this canvas hosts. While the widget is being made it is the surface asked for, which
     * the canvas has not claimed yet.
     */
    protected ?DrawingSurface $surface = null;

    /**
     * Whether the library, asked once the widget was in a window, had nothing to back the surface with.
     * The surface then stays claimed and detached, and the library is not asked again.
     */
    private bool $unbacked = false;

    private ?Closure $settleHook = null;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        ?DrawingSurface $surface = null,
    ) {
        $this->surface = $surface;

        parent::__construct($name, $kit, $parent);

        $this->surface = null;

        if ($surface) {
            $this->take($surface);
        }
    }

    /**
     * Why this toolkit cannot make a canvas to suit the surface, or null when it can.
     */
    abstract protected function unsuited(DrawingSurface $surface): ?string;

    /**
     * Whether the widget is in a window, so that it can be measured and its surface backed.
     */
    abstract protected function realized(): bool;

    /**
     * The widget's size in pixels and its pixels per point, read from the library.
     */
    abstract protected function measure(): SurfaceGeometry;

    /**
     * What the library gives the surface to draw through: a native handle, pixel memory, both or
     * neither. Called only once the widget is realized.
     *
     * @return SurfaceBacking|null null when the library cannot give the surface what it asks for
     */
    abstract protected function back(DrawingSurface $surface): ?SurfaceBacking;

    /**
     * A canvas takes its surface when it is built, so any other surface is refused.
     */
    public function queueSurface(DrawingSurface $surface): static
    {
        if ($surface !== $this->surface) {
            $this->logFailure("Canvas [{$this->path()}] did not queue a surface: a canvas takes its surface when it is built.");
        }

        return $this;
    }

    /**
     * A canvas holds its surface until it is removed, so this is refused while it has one.
     */
    public function unqueueSurface(): static
    {
        if ($this->surface) {
            $this->logFailure("Canvas [{$this->path()}] did not unqueue its surface: it holds it until it is removed.");
        }

        return $this;
    }

    public function drawingSurface(): ?DrawingSurface
    {
        return $this->surface;
    }

    public function drawable(): bool
    {
        return !$this->isRemoved() && ($this->surface?->drawable() ?? false);
    }

    public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool
    {
        $refusal = match (true) {
            $this->isRemoved() => 'it has been removed',
            $surface !== $this->surface => 'the surface is not the one it hosts',
            !($this instanceof OutputsPixels) => 'its library shows no pixel memory',
            !$this->output($pixels, ...$changed) => 'its library showed nothing',
            default => null,
        };

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] did not show its surface's pixels: {$refusal}.");
        }

        return is_null($refusal);
    }

    public function refresh(): void
    {
        $surface = $this->surface;

        if ($this->isRemoved() || is_null($surface) || $this->unbacked || !$this->realized()) {
            return;
        }

        if ($surface->status() == AttachmentStatus::DETACHED) {
            $this->attach($surface);

            return;
        }

        $geometry = $this->measure();

        if ($geometry != $surface->geometry()) {
            $backing = $this->back($surface);

            if (is_null($backing)) {
                $this->logFailure("Canvas [{$this->path()}] lost its surface's backing on a resize: the surface keeps its geometry and has nothing to draw through.");
            }

            $surface->reshape($this, $geometry, $backing ?? new SurfaceBacking());

            $this->kit->postLatest($this->uuid(), new CanvasResized(
                $this->kit->name(), $this->path(), $this->uuid(), $geometry->width, $geometry->height, $geometry->scale,
            ));
        }
    }

    /**
     * Lets the surface go before the widget is destroyed, so whoever draws never holds an attached
     * surface whose handle is gone, and the next canvas can claim it.
     */
    public function remove(): void
    {
        $this->guardLive();
        $this->letGo();

        parent::remove();
    }

    /**
     * The surface the widget is to be made for: the one asked for when the toolkit can suit it, the one
     * held afterwards, and null for a canvas with nothing to host.
     */
    protected function hosted(): ?DrawingSurface
    {
        return ($this->surface && is_null($this->unsuited($this->surface))) ? $this->surface : null;
    }

    /**
     * Claims the surface asked for. A refusal is logged and leaves the canvas with nothing to host.
     */
    private function take(DrawingSurface $surface): void
    {
        $refusal = $this->unsuited($surface);

        if (is_null($refusal) && !$surface->claim($this)) {
            $refusal = 'another host has it';
        }

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] did not take its surface: {$refusal}.", ['surface' => $surface::class]);

            return;
        }

        $this->surface = $surface;
        $this->settleHook = fn () => $this->refresh();
        $this->kit->onSettle($this->settleHook);
    }

    private function attach(DrawingSurface $surface): void
    {
        $backing = $this->back($surface);

        if (is_null($backing)) {
            $this->unbacked = true;
            $this->logFailure("Canvas [{$this->path()}] did not attach its surface: its library cannot give the surface what it asks for.", ['surface' => $surface::class]);

            return;
        }

        $geometry = $this->measure();

        if ($surface->attach($this, $geometry, $backing)) {
            $this->post(new CanvasAttached(
                $this->kit->name(), $this->path(), $this->uuid(), $geometry->width, $geometry->height, $geometry->scale,
            ));
        }
    }

    private function letGo(): void
    {
        if ($this->settleHook) {
            $this->kit->forgetSettle($this->settleHook);
            $this->settleHook = null;
        }

        if ($this->surface) {
            $this->surface->detach($this);
            $this->surface->release($this);
            $this->surface = null;
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function logFailure(string $message, array $context = []): void
    {
        $bridge = $this->kit->bridge();

        if ($bridge instanceof ToolkitLibraryConnectionBridge) {
            $bridge->logFailure($message, $context);
        }
    }
}
