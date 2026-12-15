<?php

namespace Surface\Contracts\Input;

use Surface\Contracts\Windowing\NativeWindow;

/**
 * A driver whose library reports a mouse or another pointer. It keeps one sink for each window it
 * watches and one for the machine, a null window; unwatching drops only that one's.
 */
interface WatchesPointers
{
    /**
     * Starts handing the window's pointer to the sink, or the machine's when $window is null.
     *
     * @return bool whether the driver is watching
     */
    public function watchPointer(?NativeWindow $window, PointerSink $sink): bool;

    public function unwatchPointer(?NativeWindow $window): void;
}
