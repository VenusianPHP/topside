<?php

namespace Surface\Contracts\Toolkits\Menus;

use Closure;

interface NativeMenuBar
{
    /**
     * Synchronizes this native menu bar with the given menu definition.
     *
     * @param Closure(string, bool|string|null): void $onActivate invoked when an interactive item is triggered
     */
    public function sync(MenuDefinition $bar, bool $mac, Closure $onActivate): void;

    /**
     * Makes this bar the visible menu bar (on macOS, installs it as the shared application menu bar).
     */
    public function show(): void;

    /**
     * Releases all native menu resources while the owning window is still alive.
     */
    public function release(): void;

    public function supports(StandardKind $kind): bool;
}
