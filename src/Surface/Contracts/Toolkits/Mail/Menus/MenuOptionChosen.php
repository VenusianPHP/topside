<?php

namespace Surface\Contracts\Toolkits\Mail\Menus;

final readonly class MenuOptionChosen implements MenuMail
{
    public function __construct(
        public string $window,
        public string $id,
        public string $option,
    ) {}

    public function window(): string
    {
        return $this->window;
    }

    public function id(): string
    {
        return $this->id;
    }
}
