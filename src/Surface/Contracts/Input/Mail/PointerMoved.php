<?php

namespace Surface\Contracts\Input\Mail;

/**
 * The pointer moved, in points from the window's upper-left corner.
 */
final readonly class PointerMoved implements InputMail
{
    public function __construct(
        public ?string $window,
        public float $x,
        public float $y,
        public float $dx,
        public float $dy,
    ) {}
}
