<?php

namespace Surface\Contracts\NutsAndBolts;

/** How a stroke turns at the point where two segments meet: SVG's stroke-linejoin. */
enum StrokeJoin: string
{
    /** The outer edges are extended to a point, until the miter limit cuts it to a bevel. */
    case MITER = 'miter';

    /** The corner is a circular arc, as wide as the stroke. */
    case ROUND = 'round';

    /** The corner is cut off straight, between the two outer edges' ends. */
    case BEVEL = 'bevel';
}
