<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * The order a triangle's corners run in when it faces the viewer, in the picture as it is shown: the
 * first row at the top and the first column at the left. A painter whose library sees the picture
 * turned over hands its library the opposite order.
 */
enum Winding: string
{
    case COUNTER_CLOCKWISE = 'counter-clockwise';

    case CLOCKWISE = 'clockwise';
}
