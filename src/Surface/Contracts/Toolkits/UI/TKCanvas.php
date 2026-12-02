<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\Contracts\Targets\Target;
use Surface\Graphics\DrawList;

/**
 * A rectangle the application draws itself, and a target: an engine is handed surface() to draw for, and present()
 * shows the frame it drew. size() is the allocation in the toolkit's own units, as for any primitive; surface()
 * answers the canvas's size in pixels, its scale and the one format the toolkit shows. An application that wants to
 * know the canvas changed asks watchSize(): it hears ViewResized when the size in units changed, and CanvasResized when
 * the size in pixels or the scale did, which a change of scale alone also does.
 *
 * A canvas can also be given a draw list to show, and then draws it itself: when it is shown the list, when told to
 * redraw, and whenever its size in pixels or its scale changes, whether or not the application watches. A canvas shown
 * no list draws nothing.
 */
interface TKCanvas extends TKPrimitive, Target
{
    /**
     * The draw list it shows; null when it shows nothing.
     */
    public function shown(): ?DrawList;

    /**
     * Shows $list and draws it, once the canvas has a size in pixels. Another list than the one shown is drawn in a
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
