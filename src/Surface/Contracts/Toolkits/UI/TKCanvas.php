<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\Contracts\Drawing\SurfaceHost;

/**
 * A widget that hosts a drawing surface, as a staged window does for its whole content.
 *
 * A canvas takes its surface when it is built, because a toolkit can fix at creation what depends on
 * what will draw. It attaches the surface on the first turn its widget is in a window, keeps the
 * surface's geometry and backing in line with the widget every turn, and lets the surface go when it
 * is removed. A view that hands it another surface gets a new canvas.
 */
interface TKCanvas extends TKPrimitive, SurfaceHost
{
    /**
     * Whether the canvas has its surface attached and the surface can be drawn on.
     */
    public function drawable(): bool;

    /**
     * Brings the surface in line with the widget: attaches it once the widget is in a window, and
     * reshapes it when the widget's size or scale has changed. The window's Kit calls it every turn.
     */
    public function refresh(): void;

    /**
     * Has the canvas post these events, in place of the ones before; none stops it. An event it does not
     * listen for goes on to what is around the canvas. Keys, text and commands reach only a canvas that
     * has the keyboard focus.
     */
    public function listen(CanvasEvent ...$events): static;

    /**
     * @return list<CanvasEvent>
     */
    public function listening(): array;

    /**
     * Sets the pointer's look over rectangles of the canvas, in place of the ones before. A rectangle may
     * lie wholly inside another, whose look it then replaces; one that partly overlaps an earlier one, or
     * is empty, is logged and left out. Around them the canvas keeps the cursor of its style.
     *
     * @param list<CanvasCursor> $cursors
     */
    public function setCursors(array $cursors): static;

    /**
     * @return list<CanvasCursor> the areas in force, without any left out
     */
    public function cursors(): array;

    /**
     * Sets the texts shown when the pointer rests over rectangles of the canvas, in place of the ones
     * before. One that overlaps an earlier one, or is empty, is logged and left out. While there is any,
     * the tooltip of the canvas's style is not shown.
     *
     * @param list<CanvasTooltip> $tooltips
     */
    public function setTooltips(array $tooltips): static;

    /**
     * @return list<CanvasTooltip> the areas in force, without any left out
     */
    public function tooltips(): array;

    /**
     * Whether the canvas takes the keyboard focus: when it is clicked, in the window's Tab order, and from
     * focus(). It does not until told to.
     */
    public function setFocusable(bool $focusable): static;

    public function focusable(): bool;

    /**
     * Whether Tab and Shift-Tab are commands to the canvas; until told so they move the focus on from it.
     */
    public function setTakesTab(bool $takes): static;

    public function takesTab(): bool;

    /**
     * Gives the canvas the keyboard focus, or does so once it is in a window. A canvas that cannot have it
     * logs why.
     *
     * @return bool whether the canvas has the focus or will have it
     */
    public function focus(): bool;

    /**
     * Whether the canvas is what its window sends the keyboard to. It stays so while another window is in
     * front.
     */
    public function focused(): bool;
}
