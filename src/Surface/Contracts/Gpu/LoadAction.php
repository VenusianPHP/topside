<?php

namespace Surface\Contracts\Gpu;

/** What happens to a target's pixels when a pass begins. */
enum LoadAction
{
    case CLEAR;
    case LOAD;
}
