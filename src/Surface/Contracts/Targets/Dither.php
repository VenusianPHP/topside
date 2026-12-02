<?php

namespace Surface\Contracts\Targets;

enum Dither: string
{
    case NONE = 'none';
    case ORDERED = 'ordered';
    case DIFFUSED = 'diffused';
}
