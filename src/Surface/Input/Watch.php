<?php

namespace Surface\Input;

use Surface\Contracts\Input\WatchesPointers;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Windowing\NativeWindow;

/**
 * What watches one window, or the machine: the drivers that watch it and the sinks they hand to.
 * A device no driver watches has neither.
 */
final readonly class Watch
{
    public function __construct(
        public ?NativeWindow $window,
        public ?WatchesKeyboards $keyboards,
        public ?Keyboard $keyboard,
        public ?WatchesPointers $pointers,
        public ?Pointer $pointer,
    ) {}

    /**
     * Stops both drivers watching, and lets go of what was held.
     */
    public function stop(): void
    {
        $this->keyboards?->unwatchKeyboard($this->window);
        $this->keyboard?->releaseAll();
        $this->pointers?->unwatchPointer($this->window);
        $this->pointer?->releaseAll();
    }

    /**
     * Lets go of what is held, for a window that lost focus.
     */
    public function release(): void
    {
        $this->keyboard?->releaseAll();
        $this->pointer?->releaseAll();
    }

    /**
     * @return list<object> the drivers watching
     */
    public function drivers(): array
    {
        return array_values(array_filter([$this->keyboards, $this->pointers]));
    }
}
