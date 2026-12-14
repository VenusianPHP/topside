<?php

namespace Surface\Contracts\Toolkits\Dialogs;

enum AlertStyle: string
{
    case INFORMATION = 'information';
    case WARNING = 'warning';
    case CRITICAL = 'critical';
}
