<?php

namespace Surface\Contracts\Windowing;

use Closure;
use Surface\Contracts\Drawing\SurfaceHost;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;

interface NativeWindow extends SurfaceHost
{
    public function name(): string;

    public function bridge(): WindowBridge;

    /**
     * Opens the window with one drawing surface as its whole content. The window is made to suit the
     * queued surface, and attaches it; with none queued it is a plain window. status() tells whether it did.
     */
    public function stage(WindowOptions $options = new WindowOptions()): static;

    /**
     * Closes the window and leaves it unprovisioned, ready to be staged or opened again. An attached
     * surface is detached and stays queued for the next stage.
     */
    public function close(): static;

    public function status(): ProvisioningStatus;

    /**
     * Registers a callback that runs while the native window is still alive, right before close()
     * frees it.
     */
    public function beforeClose(Closure $callback): void;

    public function title(): string;

    public function setTitle(string $title): static;

    public function focused(): bool;

    /**
     * Where the window is, or null when it is not open, when it fills a display of its own, or when its
     * library does not say.
     */
    public function place(): ?WindowPlace;

    public function onCloseRequested(Closure $callback): void;

    public function onFocusChanged(Closure $callback): void;

    public function onResized(Closure $callback): void;

    /**
     * @param Closure(WindowPlace): void $callback called with where the window is, each time that is another place
     */
    public function onMoved(Closure $callback): void;
}
