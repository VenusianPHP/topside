<?php

namespace Surface\Contracts\Input;

/**
 * A driver whose library reads game controllers as state.
 */
interface ReadsGamepads
{
    /**
     * Starts the library's controller support; true again when it is started.
     */
    public function connect(): bool;

    public function disconnect(): void;

    /**
     * Every connected controller's state now. A polled driver reads its library here; a driver that
     * wakes on descriptors answers what its last wake read.
     *
     * @return array<string, GamepadSnapshot> by id
     */
    public function snapshots(): array;
}
