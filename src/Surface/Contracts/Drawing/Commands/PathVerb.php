<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * The path verbs shared across 2D engines.
 */
enum PathVerb: int
{
    case MOVE = 0;
    case LINE = 1;
    case CUBIC = 2;
    case CLOSE = 3;
}
