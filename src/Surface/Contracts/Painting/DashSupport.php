<?php

namespace Surface\Contracts\Painting;

/**
 * What a painter's library does with a stroke's dashes: draws them with their offset, draws them
 * but cannot shift them, or ignores them.
 */
enum DashSupport: int
{
    case NATIVE = 0;
    case NO_OFFSET = 1;
    case NONE = 2;
}
