<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\Mail\Views\ScrollBarMoved;
use Surface\Contracts\Toolkits\UI\TKScrollBar as ScrollBarContract;

/**
 * A scroll bar that stands on its own. The value, the maximum and the page are kept here in the view's own
 * unit; a toolkit's bar shows them in its library's, and says what a person does with moved() and paged().
 */
abstract class TKScrollBar extends TKPrimitive implements ScrollBarContract
{
    protected bool $horizontal;

    protected float $maximum;

    protected float $page;

    protected float $value;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        bool $horizontal = false,
        float $maximum = 0.0,
        float $page = 0.0,
        float $value = 0.0,
    ) {
        $this->horizontal = $horizontal;
        $this->maximum = max(0.0, $maximum);
        $this->page = max(0.0, $page);
        $this->value = $this->held($value);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * Puts the thumb where the value is.
     */
    abstract protected function applyValue(float $value): void;

    /**
     * Gives the library a new maximum or page: how large the thumb is, where it is, and whether there is
     * anything to scroll.
     */
    abstract protected function applyRange(float $maximum, float $page): void;

    public function isHorizontal(): bool
    {
        return $this->horizontal;
    }

    public function value(): float
    {
        return $this->value;
    }

    public function setValue(float $value): static
    {
        $this->guardLive();
        $held = $this->held($value);

        if ($this->value !== $held) {
            $this->value = $held;
            $this->quietly(fn () => $this->applyValue($held));
        }

        return $this;
    }

    public function maximum(): float
    {
        return $this->maximum;
    }

    public function setMaximum(float $maximum): static
    {
        $this->guardLive();
        $maximum = max(0.0, $maximum);

        if ($this->maximum !== $maximum) {
            $this->maximum = $maximum;
            $this->value = $this->held($this->value);
            $this->quietly(fn () => $this->applyRange($this->maximum, $this->page));
        }

        return $this;
    }

    public function page(): float
    {
        return $this->page;
    }

    public function setPage(float $page): static
    {
        $this->guardLive();
        $page = max(0.0, $page);

        if ($this->page !== $page) {
            $this->page = $page;
            $this->quietly(fn () => $this->applyRange($this->maximum, $this->page));
        }

        return $this;
    }

    /**
     * Whether there is anything to scroll. A library's bar is enabled only while there is.
     */
    protected function scrolls(): bool
    {
        return $this->maximum > 0.0;
    }

    /**
     * How much of the track the thumb takes, from 0 to 1: what is seen of the content's whole length.
     */
    protected function proportion(): float
    {
        return $this->scrolls() ? $this->page / ($this->maximum + $this->page) : 1.0;
    }

    /**
     * The library reports that a person put the thumb somewhere, by dragging it or by a click its library
     * takes as a jump. Only the last place waiting is posted, since only where the bar is now matters.
     */
    protected function moved(float $value): void
    {
        $held = $this->held($value);

        if ($this->isEnabled() && $this->scrolls() && ($this->value !== $held)) {
            $this->value = $held;
            $this->postLatest($this->uuid(), new ScrollBarMoved($this->kit->name(), $this->path(), $this->uuid(), $held));
        }
    }

    /**
     * The library reports that a person clicked in the track, before the thumb (-1) or after it (1). The
     * library may leave its thumb where it was, so it is told where the page took it.
     */
    protected function paged(int $pages): void
    {
        $before = $this->value;
        $this->moved($before + $pages * $this->page);

        if ($this->value !== $before) {
            $this->quietly(fn () => $this->applyValue($this->value));
        }
    }

    private function held(float $value): float
    {
        return max(0.0, min($this->maximum, $value));
    }
}
