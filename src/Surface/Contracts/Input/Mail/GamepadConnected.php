<?php

namespace Surface\Contracts\Input\Mail;

final readonly class GamepadConnected implements InputMail
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
