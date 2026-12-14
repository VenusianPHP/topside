<?php

namespace Surface\Contracts\Toolkits\Menus;

enum BarNodeKind: string
{
    case MENU = 'menu';
    case ITEM = 'item';
    case TOGGLE = 'toggle';
    case CHOICE = 'choice';
    case SEPARATOR = 'separator';
    case STANDARD = 'standard';
}
