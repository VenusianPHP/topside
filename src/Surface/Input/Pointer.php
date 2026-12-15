<?php

namespace Surface\Input;

use Closure;
use Surface\Contracts\Input\PointerSink;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\InputException;
use Surface\Contracts\Input\Mail\PointerMoved;
use Surface\Contracts\Input\Mail\PointerPressed;
use Surface\Contracts\Input\Mail\PointerScrolled;
use Surface\Contracts\Input\Mail\PointerReleased;
use Surface\Contracts\Windowing\NativeWindow;

/**
 * The pointer on one watched window, or on the machine: where it is in points from the upper-left
 * corner, and the buttons held. A driver hands it what its library reported; it posts each change.
 */
class Pointer implements PointerSink
{
    private ?float $x = null;

    private ?float $y = null;

    /** @var array<string, PointerButton> by PointerButton value */
    private array $held = [];

    /** @var array{0: float, 1: float}|null the width and height movement is held inside */
    private ?array $bounds = null;

    /**
     * @param bool $gated true when the driver reads the machine's pointer for a window, so the window
     *                    hears it only while it is focused
     * @param Closure(object): void $post
     */
    public function __construct(
        private readonly ?NativeWindow $window,
        private readonly bool $gated,
        private readonly Closure $post,
    ) {}

    public function window(): ?string
    {
        return $this->window?->name();
    }

    /**
     * Where the pointer is; null until a driver has said.
     */
    public function x(): ?float
    {
        return $this->x;
    }

    public function y(): ?float
    {
        return $this->y;
    }

    public function held(PointerButton $button): bool
    {
        return isset($this->held[$button->value]);
    }

    /**
     * Holds the pointer inside a width and a height in points, for a device that reports movement and
     * no position: an output with no window sets it from its own size.
     *
     * @throws InputException when the size is not positive
     */
    public function confine(float $width, float $height): void
    {
        if(($width <= 0.0) || ($height <= 0.0))
        {
            throw new InputException("A pointer cannot be held inside {$width} x {$height}: the size is not positive.");
        }

        $this->bounds = [$width, $height];

        // A pointer already outside the new bounds is moved inside them, and that is a move.
        if(!is_null($this->x))
        {
            $this->move($this->within($this->x, $width), $this->within($this->y, $height), $this->x, $this->y);
        }
    }

    public function moved(float $x, float $y): void
    {
        if($this->heard())
        {
            // The first position a library reports is where the pointer starts, not a movement.
            $this->move($x, $y, $this->x ?? $x, $this->y ?? $y);
        }
    }

    public function motion(float $dx, float $dy): void
    {
        if($this->heard())
        {
            // A device that reports only movement starts the pointer at the upper-left corner.
            $from = [$this->x ?? 0.0, $this->y ?? 0.0];
            $x = $from[0] + $dx;
            $y = $from[1] + $dy;

            if($this->bounds)
            {
                $x = $this->within($x, $this->bounds[0]);
                $y = $this->within($y, $this->bounds[1]);
            }

            $this->move($x, $y, $from[0], $from[1]);
        }
    }

    public function button(PointerButton $button, bool $down): void
    {
        if($this->heard())
        {
            $this->press($button, $down);
        }
    }

    public function scrolled(float $dx, float $dy, bool $precise): void
    {
        if($this->heard() && (($dx != 0.0) || ($dy != 0.0)))
        {
            // A driver that turns a library's x around turns 0 into -0, which is still no scrolling.
            ($this->post)(new PointerScrolled($this->window(), $dx + 0.0, $dy + 0.0, $precise));
        }
    }

    /**
     * Lets go of every button held and posts each release: the window lost focus or stops being
     * watched, so this does not wait on its focus.
     */
    public function releaseAll(): void
    {
        foreach(array_values($this->held) as $button)
        {
            $this->press($button, false);
        }
    }

    /**
     * Takes the pointer to ($x, $y) from ($fromX, $fromY) and posts the move; staying put is nothing.
     */
    private function move(float $x, float $y, float $fromX, float $fromY): void
    {
        if(($x !== $this->x) || ($y !== $this->y))
        {
            $this->x = $x;
            $this->y = $y;
            ($this->post)(new PointerMoved($this->window(), $x, $y, $x - $fromX, $y - $fromY));
        }
    }

    /**
     * A button going down or up where the pointer is: the upper-left corner before any position was
     * reported. A button already in that state is nothing.
     */
    private function press(PointerButton $button, bool $down): void
    {
        if($down !== $this->held($button))
        {
            if($down)
            {
                $this->held[$button->value] = $button;
                ($this->post)(new PointerPressed($this->window(), $button, $this->x ?? 0.0, $this->y ?? 0.0));
            }
            else
            {
                unset($this->held[$button->value]);
                ($this->post)(new PointerReleased($this->window(), $button, $this->x ?? 0.0, $this->y ?? 0.0));
            }
        }
    }

    private function within(float $value, float $size): float
    {
        return max(0.0, min($size, $value));
    }

    private function heard(): bool
    {
        return !$this->gated || ($this->window?->focused() ?? true);
    }
}
