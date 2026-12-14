<?php

namespace Surface\Contracts\Toolkits;

use Surface\Contracts\Windowing\MixedFunctionWindow;

interface ToolkitBridge
{
    public function toolkit(): string;

    public function api(): ToolkitLibrary;

    public function mailbox(): Mailbox;

    /**
     * Returns the concrete primitive class mapped to a UI contract, or null when unmapped.
     *
     * @param class-string $contract
     * @return class-string|null
     */
    public function primitiveFor(string $contract): ?string;

    /**
     * Maps a UI contract to a concrete toolkit primitive class.
     *
     * @param class-string $contract
     * @param class-string $class
     */
    public function registerPrimitive(string $contract, string $class): static;

    /**
     * Attaches and returns the per-window Kit host for a live HYBRID window, or null when refused.
     */
    public function kit(MixedFunctionWindow $window): ?WindowKit;
}
