<?php

namespace Surface\Contracts\Input\Mail;

/**
 * A wheel or a touchpad scrolled: in notches, +y away from the person, or in points when $precise.
 */
final readonly class PointerScrolled implements InputMail
{
    public function __construct(
        public ?string $window,
        public float $dx,
        public float $dy,
        public bool $precise,
    ) {}
}
