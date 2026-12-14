<?php

namespace Surface\Contracts\Toolkits\Mail\Menus;

final readonly class MenuItemToggled implements MenuMail
{
    public function __construct(
        public string $window,
        public string $id,
        public bool $checked,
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
