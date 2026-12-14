<?php

namespace Surface\Contracts\Windowing;

use Closure;
use Voyager\Contracts\IOPools\LoopResource;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;

interface WindowBridge
{
    public function bringOnline(): bool;
    public function takeOffline(): bool;
    public function getEngine(): string;
    public function window(string $name): ?NativeWindow;

    /**
     * Has the library handle the events it has waiting. A window that was opened comes on screen here, and
     * is redrawn and answers input here, and each staged window's surface is brought in line with its window.
     *
     * @param float $wait seconds to wait for a first event when none is waiting; 0 returns at once
     * @return bool false when the library is offline, so nothing was handled
     */
    public function commit(float $wait = 0.0): bool;

    /**
     * Registers a callback that runs at the end of every commit() turn while the library is online.
     */
    public function afterCommit(Closure $callback): void;

    /**
     * The one resource that keeps this library turning on an event loop: it commits the bridge every
     * turn. Asking again with the same descriptor hands back the same resource; a different descriptor
     * replaces it.
     *
     * @param int|null $descriptor the loop's descriptor, for a library that sleeps inside its own wait and
     *                             has to wake when the loop does; a library that is polled ignores it
     *
     * @throws LoopResourceException when the library needs the descriptor and none is given
     */
    public function factoryResource(?int $descriptor = null): LoopResource;

    /**
     * Drops the library's loop resource, for when it has been taken off its loop. The next
     * factoryResource() makes a new one.
     */
    public function forgetResource(): void;
}
