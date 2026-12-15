<?php

namespace Surface\Contracts\Input\Mail;

use Surface\Contracts\Input\PointerButton;

final readonly class PointerReleased implements InputMail
{
    public function __construct(
        public ?string $window,
        public PointerButton $button,
        public float $x,
        public float $y,
    ) {}
}
