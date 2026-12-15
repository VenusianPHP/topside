<?php

namespace Surface\Contracts\Input\Mail;

final readonly class GamepadDisconnected implements InputMail
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
