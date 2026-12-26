<?php

namespace Surface\Contracts\Toolkits\Dialogs;

/** What can be chosen in an open dialog. */
enum OpenKind: string
{
    case FILES = 'files';
    case FOLDERS = 'folders';
    case EITHER = 'either';
}
