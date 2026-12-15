<?php

namespace Surface\Contracts\Input\Mail;

/**
 * Text a person typed into a staged window with text entry on, as the library composed it.
 */
final readonly class TextEntered implements InputMail
{
    public function __construct(
        public ?string $window,
        public string $text,
    ) {}
}
