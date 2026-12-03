<?php

namespace Surface\Contracts\Windows;

use Surface\Graphics\DrawList;
use Surface\Contracts\Targets\Target;

/**
 * A whole window from a windowing library, with no toolkit in it, and a target: an engine is handed surface() to draw
 * for, and present() shows the frame it drew in memory. size() is the window's size in the stager's own units; surface()
 * answers its size in pixels, its scale, the formats the window shows and the forms it lends its place in, which for a
 * lent place is the same object each time it is asked while the window lives.
 *
 * A window can be given a draw list to show, and then draws it itself: when it is shown the list, when told to redraw,
 * and whenever its size in pixels or its scale changes. A window shown no list draws nothing. Once it is closed it is
 * gone: nothing is asked of it again.
 */
interface StagedWindow extends Target
{
    public function title(): string;

    /** @return $this */
    public function setTitle(string $title): static;

    /** @return array{int, int} width, height in the stager's own units */
    public function size(): array;

    /** @return $this */
    public function resize(int $width, int $height): static;

    /** @return $this */
    public function show(): static;

    /** @return $this */
    public function hide(): static;

    /** Closes the window. Nothing is asked of it after this. */
    public function close(): void;

    /** Whether the window is still there: false once it closed, by close() or by its library. */
    public function isOpen(): bool;

    /**
     * The draw list it shows; null when it shows nothing.
     */
    public function shown(): ?DrawList;

    /**
     * Shows $list and draws it, once the window has a size in pixels. Another list than the one shown is drawn in a
     * frame over nothing, so nothing of the old one stays; null shows nothing and releases the frame.
     *
     * @return $this
     */
    public function setShown(?DrawList $list): static;

    /**
     * The name of the engine it draws with; null is the engine the application is configured with.
     */
    public function engine(): ?string;

    /**
     * @param string|null $engine the engine to draw with; null is the engine the application is configured with
     * @return $this
     */
    public function setEngine(?string $engine): static;

    /**
     * Draws the list it shows again, for what changed in it since it was last drawn. Nothing without a list.
     *
     * @return $this
     */
    public function redraw(): static;
}
