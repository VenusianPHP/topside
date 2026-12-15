<?php

namespace Surface\Contracts\Input\Mail;

use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;

/**
 * A key went down, or repeated while held.
 */
final readonly class KeyPressed implements InputMail
{
    /**
     * @param string|null $window the watched window's name; null for the machine's keyboard
     */
    public function __construct(
        public ?string $window,
        public Key $key,
        public Modifiers $modifiers,
        public bool $repeat,
    ) {}
}
