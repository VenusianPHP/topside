<?php

namespace Surface\Contracts\Windowing;

interface MixedFunctionWindow extends NativeWindow
{
    /**
     * Opens the window with content that widgets are placed in. Refused while a surface is queued,
     * since the surface waits for a stage.
     */
    public function open(WindowOptions $options = new WindowOptions()): bool;

    /**
     * Identifies the toolkit library that owns this window ('appkit', 'gtk', 'qt', 'raven').
     */
    public function toolkit(): string;

    /**
     * Returns the live native window handle while status() is HYBRID; null otherwise.
     */
    public function nativeWindow(): mixed;
}
