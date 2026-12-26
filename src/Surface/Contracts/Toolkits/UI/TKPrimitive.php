<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;

interface TKPrimitive
{
    public function name(): string;

    public function path(): string;

    public function uuid(): string;

    public function kit(): WindowKit;

    public function parent(): ?TKPrimitiveGroup;

    public function isRemoved(): bool;

    public function remove(): void;

    public function setVisible(bool $visible): static;

    public function isVisible(): bool;

    /**
     * Plays the view's appear transition while it is on show already: for a view that was just
     * built visible, which setVisible() has nothing to change for. Without one it does nothing.
     */
    public function playAppear(): static;

    /**
     * Hides the view at once, with no disappear transition: for a view that is built hidden and
     * was never on show.
     */
    public function hideAtOnce(): static;

    public function show(): static;

    public function hide(): static;

    public function setEnabled(bool $enabled): static;

    public function isEnabled(): bool;

    /**
     * Has the primitive take files and folders dropped on it from another application, or no longer. A
     * drop goes to the innermost primitive under the pointer that accepts files and is enabled; the column
     * that fills a window takes what nothing in it does.
     */
    public function acceptFiles(bool $accept = true): static;

    public function acceptsFiles(): bool;

    public function moveTo(int $index): static;

    public function native(): mixed;

    public function style(): Style;

    public function setStyle(Style $style): static;

    /**
     * @return array{0: int, 1: int}
     */
    public function size(): array;
}
