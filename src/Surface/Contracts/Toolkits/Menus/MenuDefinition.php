<?php

namespace Surface\Contracts\Toolkits\Menus;

interface MenuDefinition
{
    /**
     * @return list<MenuNode>
     */
    public function menus(): array;
}
