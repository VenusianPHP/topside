<?php

namespace Surface\Contracts\Toolkits\UI;

/**
 * A scroll bar that stands on its own, beside a surface that scrolls content it draws itself. It counts in
 * whatever unit its view does: rows, lines or points.
 */
interface TKScrollBar extends TKPrimitive
{
    /**
     * Whether it runs across. Fixed when it is built.
     */
    public function isHorizontal(): bool;

    /**
     * Where it stands, from 0 to the maximum.
     */
    public function value(): float;

    public function setValue(float $value): static;

    /**
     * The greatest value it takes: the length of the content less what is seen of it. With 0 there is
     * nothing to scroll, and the bar is of no use to a person whether it is enabled or not.
     */
    public function maximum(): float;

    /**
     * A value past the new maximum comes down to it.
     */
    public function setMaximum(float $maximum): static;

    /**
     * How much of the content is seen at once. It sets how large the thumb is, and how far a click in the
     * track moves.
     */
    public function page(): float;

    public function setPage(float $page): static;
}
