<?php

namespace Surface\Contracts\NutsAndBolts;

/** Which side of a path is inside it when its lines cross themselves: SVG's fill-rule. */
enum FillRule: string
{
    /** A point is inside when the path winds around it a net number of times other than zero. */
    case NON_ZERO = 'nonzero';

    /** A point is inside when a line from it crosses the path an odd number of times. */
    case EVEN_ODD = 'evenodd';
}
