<?php

namespace Surface\Contracts\Input;

/**
 * Where a pointer driver hands what its library reported. Positions are in points from the window's
 * upper-left corner.
 */
interface PointerSink
{
    public function moved(float $x, float $y): void;

    /**
     * Movement from a device that reports how far it moved and not where it is.
     */
    public function motion(float $dx, float $dy): void;

    public function button(PointerButton $button, bool $down): void;

    /**
     * @param bool $precise false for wheel notches, +y away from the person; true for points, from a
     *                      device that reports them
     */
    public function scrolled(float $dx, float $dy, bool $precise): void;
}
