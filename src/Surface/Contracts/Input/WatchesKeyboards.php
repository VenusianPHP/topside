<?php

namespace Surface\Contracts\Input;

use Surface\Contracts\Windowing\NativeWindow;

/**
 * A driver whose library reports keys and text. It keeps one sink for each window it watches and one
 * for the machine, a null window; unwatching drops only that one's.
 */
interface WatchesKeyboards
{
    /**
     * Starts handing the window's keys and text to the sink, or the machine's when $window is null.
     * A driver of a window library refuses a window its package did not make and logs why.
     *
     * @return bool whether the driver is watching
     */
    public function watchKeyboard(?NativeWindow $window, KeyboardSink $sink): bool;

    public function unwatchKeyboard(?NativeWindow $window): void;

    /**
     * Turns text on or off for a watched window. A library that composes text only when asked is
     * asked here; one that always does answers true.
     *
     * @return bool false when the library could not do it, or the window is not watched
     */
    public function textEntry(?NativeWindow $window, bool $on): bool;
}
