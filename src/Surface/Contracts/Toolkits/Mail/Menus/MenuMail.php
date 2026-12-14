<?php

namespace Surface\Contracts\Toolkits\Mail\Menus;

interface MenuMail
{
    public function window(): string;

    public function id(): string;
}
