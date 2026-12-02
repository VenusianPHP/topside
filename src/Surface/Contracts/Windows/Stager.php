<?php

namespace Surface\Contracts\Windows;

/** A windowing library that opens staged windows and delivers their events. */
interface Stager
{
    /**
     * Opens a window of $width by $height in the stager's own units, titled $title. It is opened hidden; show() shows it.
     *
     * @throws WindowException When the library cannot open it.
     */
    public function open(string $title, int $width, int $height): StagedWindow;

    /** Hands the library its turn to deliver the events of its windows, without waiting. */
    public function pump(): void;
}
