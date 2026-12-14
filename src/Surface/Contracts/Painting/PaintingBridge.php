<?php

namespace Surface\Contracts\Painting;

interface PaintingBridge
{
    public function bringOnline(): bool;

    public function takeOffline(): bool;

    public function online(): bool;

    public function painter(string $name): ?Painter;

    /**
     * Whether this bridge's painters may run on a thread that is not the process's main thread.
     */
    public function leavesMainThread(): bool;
}
