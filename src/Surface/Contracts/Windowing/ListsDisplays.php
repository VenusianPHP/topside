<?php

namespace Surface\Contracts\Windowing;

/**
 * A windowing bridge whose library reports the displays there are.
 */
interface ListsDisplays
{
    /**
     * @return list<Display> every display, the main one first
     */
    public function displays(): array;

    /**
     * The display most of the window is on; null when the window is not open.
     */
    public function displayOf(NativeWindow $window): ?Display;
}
