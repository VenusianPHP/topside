<?php

namespace Surface\Contracts\Input\Mail;

use Surface\Contracts\Input\GamepadButton;

final readonly class GamepadButtonReleased implements InputMail
{
    public function __construct(
        public string $id,
        public GamepadButton $button,
    ) {}
}
