<?php

namespace Surface\Toolkits\UI;

use WeakReference;
use Surface\Contracts\Toolkits\UI\TKCanvas;

/**
 * A view's hold on the keyboard focus of one of its canvases. A view keeps no primitives, so it keeps this,
 * as it keeps the canvas's surface, and hands the same one on every render.
 */
final class KeyboardFocus
{
    /** @var WeakReference<TKCanvas>|null */
    private ?WeakReference $canvas = null;

    /** The focus was asked for while there was no canvas to give it to. */
    private bool $wanted = false;

    /**
     * Gives the canvas the focus, or does so once there is one.
     *
     * @return bool false when the canvas cannot have it
     */
    public function take(): bool
    {
        $canvas = $this->canvas();
        $this->wanted = is_null($canvas);

        return $canvas?->focus() ?? true;
    }

    public function held(): bool
    {
        return $this->canvas()?->focused() ?? false;
    }

    /**
     * The canvas this stands for from now on, which takes the focus when it was asked for before.
     */
    public function bind(TKCanvas $canvas): void
    {
        $this->canvas = WeakReference::create($canvas);

        if ($this->wanted) {
            $this->take();
        }
    }

    private function canvas(): ?TKCanvas
    {
        $canvas = $this->canvas?->get();

        return $canvas?->isRemoved() ? null : $canvas;
    }
}
