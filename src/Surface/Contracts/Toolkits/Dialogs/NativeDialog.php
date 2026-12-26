<?php

namespace Surface\Contracts\Toolkits\Dialogs;

use Surface\Contracts\Toolkits\UI\TKPrimitive;

/**
 * A library's dialog around a column that holds a view, over one window. It is made before the view is
 * mounted, so the column is empty at first. While it is on screen the window under it takes no input, and
 * the application's loop goes on turning.
 */
interface NativeDialog
{
    /**
     * Brings the dialog on screen at the size its content asks for. Called once, when the content is there.
     * It does not wait for an answer: the dialog's buttons post their mail, and a button's role says which of
     * them Return and Escape press, also while a text input has the focus.
     *
     * @param TKPrimitive|null $focus what has the keyboard focus at first; null for what the library chooses
     */
    public function show(?TKPrimitive $focus): void;

    /**
     * Gives the dialog the size its content asks for now. Called each time the view has rendered again.
     */
    public function fit(): void;

    /**
     * Takes the dialog off the screen and lets go of it. The content is removed right after. Called once,
     * also for a dialog that was never shown.
     */
    public function close(): void;
}
