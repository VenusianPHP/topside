<?php

namespace Surface\Contracts\Input\Mail;

use Surface\Contracts\Input\GamepadButton;

final readonly class GamepadButtonPressed implements InputMail
{
    public function __construct(
        public string $id,
        public GamepadButton $button,
    ) {}
}
