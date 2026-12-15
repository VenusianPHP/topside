<?php

namespace Surface\Contracts\Input\Mail;

use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;

final readonly class KeyReleased implements InputMail
{
    /**
     * @param string|null $window the watched window's name; null for the machine's keyboard
     */
    public function __construct(
        public ?string $window,
        public Key $key,
        public Modifiers $modifiers,
    ) {}
}
