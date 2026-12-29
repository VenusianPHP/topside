<?php

namespace Surface\Contracts\Windowing;

use Closure;

/**
 * A window whose library can take it out of an ordinary window and back, while it is open. A window
 * that is not one stays windowed.
 */
interface ChangesWindowMode
{
    /**
     * The mode the window is in now, as its library last reported it.
     */
    public function mode(): WindowMode;

    /**
     * Asks for the mode, on that display or on the one the window is on. A library takes a window
     * into full screen over more than one turn: the mode is the new one once onModeChanged() says so.
     *
     * @return bool false, logged, when the window is not open or the library cannot
     */
    public function setMode(WindowMode $mode, ?Display $display = null): bool;

    /**
     * A windowed window's size, in points.
     *
     * @return bool false in another mode, and when the window is not open
     */
    public function resize(int $width, int $height): bool;

    /**
     * @param Closure(WindowMode): void $changed called with the new mode once the library reports it,
     *        also when a person left full screen with the window's own button or a key
     */
    public function onModeChanged(Closure $changed): void;
}
